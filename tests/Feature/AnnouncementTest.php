<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\Text\Markdown;
use AtlasTorrent\Repositories\AnnouncementRepository;
use AtlasTorrent\Repositories\ModerationLogRepository;
use AtlasTorrent\Repositories\NotificationRepository;
use AtlasTorrent\Repositories\UserPreferenceRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\Staff\AnnouncementService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Publication d'une actualité : chaque membre, l'auteur compris, reçoit une
 * notification qui mène au post lui-même ; une annonce masquée n'est plus
 * lisible. La suite nettoie ses données, elle peut être relancée.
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
        $test->suite('Actualités (ignoré — base injoignable)');

        return;
    }

    $test->suite('Actualités : publication et notification à tous');

    $roleId = (int) $connection->scalar(
        'SELECT `id` FROM `roles` WHERE `name` = :n',
        ['n' => 'member'],
    );

    // Trois membres : l'auteur (qui publie) et deux autres. Le post doit
    // notifier les trois — « tous les membres sans exception ».
    $membres = [];

    foreach (['auteur', 'autre_a', 'autre_b'] as $suffixe) {
        $pseudo = 'news_' . $suffixe . '_' . bin2hex(random_bytes(3));
        $connection->execute(
            'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
             VALUES (:u, :c, :p, :s, :k, :r)',
            [
                'u' => $pseudo,
                'c' => UserRepository::canonicalize($pseudo),
                'p' => password_hash('x', PASSWORD_DEFAULT),
                's' => password_hash('x', PASSWORD_DEFAULT),
                'k' => bin2hex(random_bytes(32)),
                'r' => $roleId,
            ],
        );
        $membres[$suffixe] = (int) $connection->scalar(
            'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
            ['c' => UserRepository::canonicalize($pseudo)],
        );
    }

    $auteurId = $membres['auteur'];

    $service = new AnnouncementService(
        new AnnouncementRepository($connection),
        new UserRepository($connection),
        new NotificationService(
            new NotificationRepository($connection),
            new PreferenceService(new UserPreferenceRepository($connection)),
        ),
        new ModerationLogService(new ModerationLogRepository($connection), $config),
        new Markdown(),
        $config,
    );

    $titre = 'News de test ' . bin2hex(random_bytes(3));
    $annonceId = $service->publish($titre, '**Contenu** de l\'actualité.', $auteurId);

    foreach (['auteur', 'autre_a', 'autre_b'] as $suffixe) {
        $userId = $membres[$suffixe];
        $notification = $connection->selectOne(
            'SELECT `type`, `title`, `url`, `is_read`
             FROM `notifications`
             WHERE `user_id` = :u AND `subject_type` = \'announcement\' AND `subject_id` = :a
             ORDER BY `id` DESC LIMIT 1',
            ['u' => $userId, 'a' => $annonceId],
        );

        $test->same($suffixe . ' : notification reçue', 'announcement', $notification['type'] ?? null);
        $test->same($suffixe . ' : titre de la notification', $titre, $notification['title'] ?? null);
        $test->same($suffixe . ' : le clic mène au post', '/annonces/' . $annonceId, $notification['url'] ?? null);
    }

    // La page publique lisible tant que l'annonce est diffusée, introuvable
    // dès qu'elle est masquée.
    $active = $service->findActive($annonceId);
    $test->same('le post actif est lisible', $titre, $active['title']);

    // La liste publique montre le post diffusé, puis le cache une fois masqué.
    $liste = $service->activePage(1);
    $trouvee = false;
    foreach ($liste['items'] as $item) {
        if ((int) $item['id'] === $annonceId) {
            $trouvee = true;
        }
    }
    $test->assert('la liste publique montre l\'annonce diffusée', $trouvee);

    $service->setActive($annonceId, false, $auteurId);

    try {
        $service->findActive($annonceId);
        $test->assert('une annonce masquée n\'est plus lisible', false);
    } catch (NotFoundException) {
        $test->assert('une annonce masquée n\'est plus lisible', true);
    }

    $liste = $service->activePage(1);
    $trouvee = false;
    foreach ($liste['items'] as $item) {
        if ((int) $item['id'] === $annonceId) {
            $trouvee = true;
        }
    }
    $test->assert('la liste publique cache l\'annonce masquée', !$trouvee);

    // --- Nettoyage : annonce, notifications, membres créés pour le test.
    // L'annonce notifie tout le site (diffusion, pas seulement les comptes
    // créés ici) : le nettoyage cible le sujet de la notification
    // (`subject_id` = cette annonce), pas seulement les trois comptes de
    // test, sans quoi les comptes réels du seed accumulent une notification
    // à chaque passage de la suite.
    $connection->execute('DELETE FROM `announcements` WHERE `id` = :id', ['id' => $annonceId]);
    $connection->execute(
        'DELETE FROM `notifications` WHERE `type` = \'announcement\' AND `subject_type` = \'announcement\' AND `subject_id` = :id',
        ['id' => $annonceId],
    );
    $connection->execute(
        'DELETE FROM `users` WHERE `id` IN (:a, :b, :c)',
        ['a' => $membres['auteur'], 'b' => $membres['autre_a'], 'c' => $membres['autre_b']],
    );
};
