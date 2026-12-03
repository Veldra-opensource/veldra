<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Re-rendu des anciennes descriptions : une bande-annonce YouTube publiée
 * avant son intégration devient un lecteur, le reste ne bouge pas.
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
        $test->suite('Re-rendu des descriptions avec bande-annonce (ignoré — base injoignable)');

        return;
    }

    $test->suite('Re-rendu des descriptions avec bande-annonce');

    $name = 'ry_' . bin2hex(random_bytes(3));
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

    $creer = static function (string $description, string $ancienRendu) use ($connection, $userId, $categorieId, $name): int {
        $connection->execute(
            'INSERT INTO `torrents`
                (`category_id`, `uploader_id`, `title`, `info_hash`, `description`,
                 `description_rendered`, `size_bytes`, `file_count`, `status`)
             VALUES (:cat, :user, :titre, :hash, :description, :rendu, 1, 1, \'active\')',
            [
                'cat' => $categorieId,
                'user' => $userId,
                'titre' => $name . ' ' . bin2hex(random_bytes(2)),
                'hash' => bin2hex(random_bytes(20)),
                'description' => $description,
                'rendu' => $ancienRendu,
            ],
        );

        return $connection->lastInsertId();
    };

    $rendu = static fn (int $id): string => (string) $connection->scalar(
        'SELECT `description_rendered` FROM `torrents` WHERE `id` = :id',
        ['id' => $id],
    );

    $ids = [];

    try {
        $ids[] = $yt = $creer("## Bande annonce\n[![0](https://img.youtube.com/vi/FeVuvNm0SsE/0.jpg)](https://www.youtube.com/watch?v=FeVuvNm0SsE)", '<p>ancien lien</p>');
        $ids[] = $court = $creer('https://youtu.be/dQw4w9WgXcQ', '<p>ancien lien</p>');
        $ids[] = $autre = $creer('Aucune vidéo ici.', '<p>rendu conservé</p>');

        $migration = require $basePath . '/database/migrations/0131_rerender_descriptions_with_youtube.php';
        $migration->up($connection);

        $test->assert('miniature YouTube devenue lecteur', str_contains($rendu($yt), 'src="https://www.youtube-nocookie.com/embed/FeVuvNm0SsE"'));
        $test->assert('lien youtu.be devenu lecteur', str_contains($rendu($court), 'src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"'));
        $test->same('description sans vidéo intacte', '<p>rendu conservé</p>', $rendu($autre));

        $avant = $rendu($yt);
        $migration->up($connection);
        $test->same('relancer ne change rien', $avant, $rendu($yt));
    } finally {
        foreach ($ids as $id) {
            $connection->execute('DELETE FROM `torrents` WHERE `id` = :id', ['id' => $id]);
        }

        $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);
    }
};
