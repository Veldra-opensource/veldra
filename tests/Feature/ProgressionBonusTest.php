<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\ProgressionService;
use AtlasTorrent\Services\TrackerClient;

require_once __DIR__ . '/../Unit/TrackerClientTest.php';

/**
 * Progression et points bonus contre la base réelle.
 *
 * Vérifie le pipeline qui, à chaque synchronisation des compteurs du tracker,
 * crédite les points bonus (proportionnel au seed, ancré sur la réputation,
 * gelé sous restriction, idempotent) et recalcule l'expérience et le niveau.
 * La suite nettoie ses comptes, elle peut être relancée indéfiniment.
 */
return static function (TestRunner $test): void {
    $basePath = dirname(__DIR__, 2);

    Env::load($basePath . '/.env');
    $config = new Config($basePath . '/config');
    $config->load();

    $logger = new Logger($basePath . '/storage/logs', 'critical');
    $connection = new Connection((array) $config->get('database.connections.migration', []), $logger);

    try {
        $connection->scalar('SELECT 1');
    } catch (DatabaseException) {
        $test->suite('Progression et bonus (ignoré — base injoignable)');

        return;
    }

    $settings = new SettingRepository($connection);
    $users = new UserRepository($connection);
    $journal = new \AtlasTorrent\Services\Staff\ModerationLogService(
        new \AtlasTorrent\Repositories\ModerationLogRepository($connection),
        $config,
    );
    $bonus = new BonusService(new BonusRepository($connection), $users, $settings, $connection, $journal,
        new \AtlasTorrent\Services\NotificationService(
            new \AtlasTorrent\Repositories\NotificationRepository($connection),
            new \AtlasTorrent\Services\PreferenceService(
                new \AtlasTorrent\Repositories\UserPreferenceRepository($connection),
            ),
        )
    );
    $progression = new ProgressionService($users, new ForumPostRepository($connection));

    // Réglages figés pour des résultats déterministes ; restaurés à la fin.
    $clefs = ['bonus.enabled', 'bonus.seed_rate_per_hour', 'bonus.reputation_cap', 'bonus.points_per_gb'];
    $saved = [];
    $valeurs = [
        'bonus.enabled' => '1',
        'bonus.seed_rate_per_hour' => '1',
        'bonus.reputation_cap' => '200',
        'bonus.points_per_gb' => '10',
    ];

    foreach ($clefs as $clef) {
        $saved[$clef] = $settings->value($clef);
        $connection->execute(
            'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`)
             VALUES (:k, :v, "string", "bonus", 0)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            ['k' => $clef, 'v' => $valeurs[$clef]],
        );
    }

    $roleId = (int) $connection->scalar(
        'SELECT `id` FROM `roles` WHERE `name` = :n',
        ['n' => 'newcomer'],
    );

    $crees = [];

    $creerUtilisateur = static function (array $extra = []) use ($connection, $roleId, &$crees): int {
        $username = 'bonustest_' . bin2hex(random_bytes(4));
        $connection->execute(
            'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
             VALUES (:u, :c, :p, :s, :k, :r)',
            [
                'u' => $username,
                'c' => UserRepository::canonicalize($username),
                'p' => password_hash('x', PASSWORD_DEFAULT),
                's' => password_hash('x', PASSWORD_DEFAULT),
                'k' => bin2hex(random_bytes(32)),
                'r' => $roleId,
            ],
        );
        $id = (int) $connection->scalar(
            'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
            ['c' => UserRepository::canonicalize($username)],
        );

        if ($extra !== []) {
            $affectations = implode(', ', array_map(
                static fn (string $colonne): string => "`{$colonne}` = :{$colonne}",
                array_keys($extra),
            ));
            $connection->execute(
                "UPDATE `users` SET {$affectations} WHERE `id` = :id",
                $extra + ['id' => $id],
            );
        }

        $crees[] = $id;

        return $id;
    };

    try {
        // --- Progression : paliers et niveau ---
        $test->suite('Progression');

        $test->same('niveau 1 à 0 XP', 1, $progression->levelForExperience(0));
        $test->same('niveau 1 juste sous le palier', 1, $progression->levelForExperience(199));
        $test->same('niveau 2 au palier', 2, $progression->levelForExperience(200));
        $test->same('niveau 3 à 600 XP', 3, $progression->levelForExperience(600));
        $test->same('niveau 10 à 9 000 XP', 10, $progression->levelForExperience(9000));
        $test->same('palier du niveau 1', 0, $progression->experienceForLevel(1));
        $test->same('palier du niveau 10', 9000, $progression->experienceForLevel(10));

        $id = $creerUtilisateur(['seedtime_seconds' => 3600 * 200]);
        $progression->evaluate($id);
        $user = $users->findById($id);
        $test->same('200 h de seed → 200 XP', 200, (int) $user?->experience);
        $test->same('200 XP → niveau 2', 2, (int) $user?->level);
        $progression->evaluate($id);
        $test->same('évaluation idempotente', 200, (int) $users->findById($id)?->experience);

        $idUpload = $creerUtilisateur(['uploaded' => 2 * 1024 * 1024 * 1024]);
        $progression->evaluate($idUpload);
        $test->same('2 Go partagés → 20 XP', 20, (int) $users->findById($idUpload)?->experience);

        // --- Points bonus : gain, idempotence, ancrage, gel ---
        $test->suite('Points bonus');

        $idSeed = $creerUtilisateur(['seedtime_seconds' => 7200]);
        $earned = $bonus->earnSeedBonus($users->findById($idSeed));
        $test->same('2 h de seed → 2 points', 2.0, $earned);
        $test->same('solde réaligné sur le registre', 2.0, (float) $users->findById($idSeed)?->bonusPoints);

        $again = $bonus->earnSeedBonus($users->findById($idSeed));
        $test->same('rejouer ne rapporte rien', 0.0, $again);

        $connection->execute(
            'UPDATE `users` SET `seedtime_seconds` = :s WHERE `id` = :id',
            ['s' => 10800, 'id' => $idSeed],
        );
        $delta = $bonus->earnSeedBonus($users->findById($idSeed));
        $test->same('seul le delta rapporte (1 h de plus)', 1.0, $delta);
        $test->same('solde cumulé', 3.0, (float) $users->findById($idSeed)?->bonusPoints);

        $idRep = $creerUtilisateur(['seedtime_seconds' => 7200, 'reputation' => 100]);
        $rep = $bonus->earnSeedBonus($users->findById($idRep));
        $test->same('réputation 100 → multiplicateur ×2', 4.0, $rep);

        $idRestreint = $creerUtilisateur(['seedtime_seconds' => 7200, 'restriction_level' => 3]);
        $restreint = $bonus->earnSeedBonus($users->findById($idRestreint));
        $test->same('compte restreint : aucun gain', 0.0, $restreint);
        $test->same('solde du compte restreint intact', 0.0, (float) $users->findById($idRestreint)?->bonusPoints);

        // --- Conversion des points en upload crédité ---
        $test->suite('Conversion des points en upload');

        $test->same('taux lisible', 10, $bonus->pointsPerGigabyte());

        $idAchat = $creerUtilisateur(['seedtime_seconds' => 3600 * 10]);
        $test->same('solde préparé', 10.0, $bonus->earnSeedBonus($users->findById($idAchat)));

        $refuse = $bonus->purchaseRatio($idAchat, 0);
        $test->same('montant invalide refusé', 0.0, $refuse);

        $test->same('solde insuffisant (2 Go = 20 pts)', 0.0, $bonus->purchaseRatio($idAchat, 2));
        $test->same('solde intact après refus', 10.0, (float) $users->findById($idAchat)?->bonusPoints);
        $test->same('aucun upload crédité après refus', 0, (int) $users->findById($idAchat)?->creditedUpload);

        $depense = $bonus->purchaseRatio($idAchat, 1);
        $test->same('1 Go = 10 points dépensés', 10.0, $depense);
        $test->same('solde réaligné à zéro', 0.0, (float) $users->findById($idAchat)?->bonusPoints);
        $test->same(
            '1 Go crédité sur le compteur séparé',
            1 * 1024 * 1024 * 1024,
            (int) $users->findById($idAchat)?->creditedUpload,
        );

        $totalSpend = (float) $connection->scalar(
            'SELECT COALESCE(SUM(`delta`), 0) FROM `bonus_events`
             WHERE `user_id` = :id AND `reason` = "spend"',
            ['id' => $idAchat],
        );
        $test->same('mouvement "spend" au registre', -10.0, $totalSpend);

        $test->same('solde épuisé : nouvelle conversion refusée', 0.0, $bonus->purchaseRatio($idAchat, 1));
        $test->same('crédit inchangé après refus', 1 * 1024 * 1024 * 1024, (int) $users->findById($idAchat)?->creditedUpload);

        $connection->execute(
            'UPDATE `users` SET `seedtime_seconds` = :s WHERE `id` = :id',
            ['s' => 3600 * 12, 'id' => $idAchat],
        );
        $test->same('2 h de seed de plus → 2 points', 2.0, $bonus->earnSeedBonus($users->findById($idAchat)));
        $test->same('solde recalculé après gain', 2.0, (float) $users->findById($idAchat)?->bonusPoints);

        // --- Synchronisation complète depuis le tracker ---
        $test->suite('Synchronisation depuis le tracker');

        $http = new FakeHttpClient();
        $config->set('tracker.api.url', 'https://tracker.veldra.cc');
        $config->set('tracker.api.key', 'une-cle-de-test-assez-longue');
        $tracker = new TrackerClient($config, $http, $logger);

        $idSync = $creerUtilisateur();
        $http->next = ['ok' => true, 'status' => 200, 'body' => json_encode(['users' => [
            (string) $idSync => ['uploaded' => 0, 'downloaded' => 0, 'seedtime_seconds' => 7200],
        ]])];
        $stats = $tracker->userStats([$idSync]);
        $test->assert('statistiques remontées du tracker', isset($stats[$idSync]));
        $test->same('compteur seed écrit côté web', 7200, $stats[$idSync]['seedtime_seconds']);

        $users->updateTrackerStats($idSync, $stats[$idSync]['uploaded'], $stats[$idSync]['downloaded'], $stats[$idSync]['seedtime_seconds']);
        $earned = $bonus->earnSeedBonus($users->findById($idSync));
        $test->same('synchronisation → bonus crédité', 2.0, $earned);
    } finally {
        // Nettoyage : comptes (bonus_events partent en cascade) et réglages.
        foreach ($crees as $id) {
            $connection->execute('DELETE FROM `bonus_events` WHERE `user_id` = :id', ['id' => $id]);
            $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $id]);
        }

        foreach ($clefs as $clef) {
            if ($saved[$clef] === null) {
                $connection->execute('DELETE FROM `settings` WHERE `key` = :k', ['k' => $clef]);
            } else {
                $connection->execute(
                    'UPDATE `settings` SET `value` = :v WHERE `key` = :k',
                    ['k' => $clef, 'v' => $saved[$clef]],
                );
            }
        }
    }

    $test->assert('comptes de test supprimés', $users->findById($idSync) === null);
};
