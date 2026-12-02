<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\ModerationLogRepository;
use AtlasTorrent\Repositories\NotificationRepository;
use AtlasTorrent\Repositories\PermissionRepository;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Repositories\UserPreferenceRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Services\Torrent\SeedVerificationService;
use AtlasTorrent\Services\Torrent\TorrentValidationService;
use AtlasTorrent\Services\Torrent\UnseededRejectionService;
use AtlasTorrent\Services\TrackerClient;

require_once __DIR__ . '/../Unit/HitAndRunSeedProgressTest.php';

/**
 * Refus automatique des publications restées sans seed au-delà du délai.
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
        $test->suite('Refus automatique sans seed (ignoré — base injoignable)');

        return;
    }

    $test->suite('Refus automatique sans seed');

    $settings = new SettingRepository($connection);
    $delaiAvant = $settings->value(UnseededRejectionService::SETTING);
    $settings->upsert(UnseededRejectionService::SETTING, '48');

    $name = 'ar_' . bin2hex(random_bytes(3));
    $connection->execute(
        'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
         VALUES (:u, :c, :p, :s, :k, (SELECT `id` FROM `roles` ORDER BY `id` LIMIT 1))',
        [
            'u' => $name,
            'c' => UserRepository::canonicalize($name),
            'p' => password_hash('x', PASSWORD_DEFAULT),
            's' => password_hash('x', PASSWORD_DEFAULT),
            'k' => bin2hex(random_bytes(32)),
        ],
    );
    $userId = (int) $connection->scalar('SELECT `id` FROM `users` WHERE `username` = :n', ['n' => $name]);
    $categorieId = (int) $connection->scalar('SELECT `id` FROM `torrent_categories` LIMIT 1');

    // Âge en heures et seed de l'auteur vu par le tracker (null = muet).
    $cas = [
        'vieux-sans-seed' => [72, false],
        'vieux-en-seed' => [72, true],
        'vieux-muet' => [72, null],
        'recent-sans-seed' => [10, false],
        'deja-valide' => [72, false],
    ];
    $ids = [];
    $routes = [];

    foreach ($cas as $etiquette => [$age, $seed]) {
        $hash = bin2hex(random_bytes(20));
        $connection->execute(
            'INSERT INTO `torrents`
                (`category_id`, `uploader_id`, `title`, `info_hash`, `description`,
                 `description_rendered`, `size_bytes`, `file_count`, `status`, `created_at`)
             VALUES (:cat, :user, :titre, :hash, \'x\', \'<p>x</p>\', 1, 1, \'pending\',
                     NOW() - INTERVAL :age HOUR)',
            ['cat' => $categorieId, 'user' => $userId, 'titre' => $name . ' ' . $etiquette, 'hash' => $hash, 'age' => $age],
        );
        $ids[$etiquette] = (int) $connection->scalar('SELECT `id` FROM `torrents` WHERE `info_hash` = :h', ['h' => $hash]);

        if ($etiquette === 'deja-valide') {
            // Déjà validée une fois, repassée en attente après modification.
            $connection->execute(
                'INSERT IGNORE INTO `validated_torrent_publications` (`user_id`, `info_hash`) VALUES (:u, :h)',
                ['u' => $userId, 'h' => $hash],
            );
        }

        if ($seed !== null) {
            $routes['https://tracker.test/api/internal/torrents/' . $ids[$etiquette] . '/seeded-by/' . $userId]
                = ['ok' => true, 'status' => 200, 'body' => json_encode(['seeding' => $seed])];
        }
    }

    $config->set('tracker.api.url', 'https://tracker.test');
    $config->set('tracker.api.key', 'une-cle-de-test-assez-longue');
    $seedCheck = new SeedVerificationService(new TrackerClient($config, new RoutedFakeHttpClient($routes), $logger));
    $publications = new TorrentPublishRepository($connection);

    $service = new UnseededRejectionService(
        $publications,
        $seedCheck,
        new TorrentValidationService(
            $publications,
            new PermissionService(new PermissionRepository($connection), new RoleRepository($connection), new ArrayCache(), $config),
            new NotificationService(
                new NotificationRepository($connection),
                new PreferenceService(new UserPreferenceRepository($connection)),
            ),
            new ModerationLogService(new ModerationLogRepository($connection), $config),
            $seedCheck,
        ),
        $settings,
    );

    $statut = static fn (string $cle): string => (string) $connection->scalar(
        'SELECT `status` FROM `torrents` WHERE `id` = :id',
        ['id' => $ids[$cle]],
    );

    try {
        $service->run();

        $test->same('vieux et sans seed : refusé', 'removed', $statut('vieux-sans-seed'));
        $test->same('vieux mais en seed : gardé', 'pending', $statut('vieux-en-seed'));
        $test->same('tracker muet : gardé', 'pending', $statut('vieux-muet'));
        $test->same('récent sans seed : gardé', 'pending', $statut('recent-sans-seed'));
        $test->same('déjà validé une fois : gardé', 'pending', $statut('deja-valide'));

        $notif = (string) $connection->scalar(
            'SELECT `title` FROM `notifications` WHERE `user_id` = :u AND `type` = \'torrent.rejected\' ORDER BY `id` DESC LIMIT 1',
            ['u' => $userId],
        );
        $test->assert('l\'auteur est prévenu avec le motif', str_contains($notif, 'non mis en seed dans les 48 heures'));

        $settings->upsert(UnseededRejectionService::SETTING, '0');
        $test->same('délai à 0 : désactivé', ['rejected' => 0, 'seeding' => 0, 'unknown' => 0], $service->run());

        $journal = (string) $connection->scalar(
            'SELECT `action` FROM `moderation_log` WHERE `target_type` = \'torrent\' AND `target_id` = :id',
            ['id' => $ids['vieux-sans-seed']],
        );
        $test->same('journal : refus automatique', 'torrent.auto_rejected', $journal);
    } finally {
        $connection->execute('DELETE FROM `notifications` WHERE `user_id` = :u', ['u' => $userId]);
        $connection->execute(
            'DELETE FROM `moderation_log` WHERE `target_type` = \'torrent\' AND `target_id` IN (' . implode(',', array_map('intval', $ids)) . ')',
        );
        $connection->execute('DELETE FROM `torrents` WHERE `uploader_id` = :u', ['u' => $userId]);
        $connection->execute('DELETE FROM `users` WHERE `id` = :u', ['u' => $userId]);

        if ($delaiAvant === null) {
            $connection->execute('DELETE FROM `settings` WHERE `key` = :k', ['k' => UnseededRejectionService::SETTING]);
        } else {
            $settings->set(UnseededRejectionService::SETTING, $delaiAvant);
        }
    }
};
