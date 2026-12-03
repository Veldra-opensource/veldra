<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Re-rendu des anciennes descriptions : une image TMDB ou zupimages publiée
 * avant leur autorisation devient une vraie image, le reste ne bouge pas.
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
        $test->suite('Re-rendu des descriptions avec images (ignoré — base injoignable)');

        return;
    }

    $test->suite('Re-rendu des descriptions avec images');

    $name = 'rr_' . bin2hex(random_bytes(3));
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
        $ids[] = $zup = $creer('![Team](https://zupimages.net/up/26/44/9vxf.png)', '<p>ancien lien</p>');
        $ids[] = $tmdb = $creer('![](https://image.tmdb.org/t/p/w780/abc.jpg)', '<p>ancien lien</p>');
        $ids[] = $autre = $creer('Aucune image ici.', '<p>rendu conservé</p>');

        $migration = require $basePath . '/database/migrations/0130_rerender_descriptions_with_images.php';
        $migration->up($connection);

        $test->assert('image zupimages rendue', str_contains($rendu($zup), 'src="https://zupimages.net/up/26/44/9vxf.png"'));
        $test->assert('image TMDB rendue', str_contains($rendu($tmdb), 'src="https://image.tmdb.org/t/p/w780/abc.jpg"'));
        $test->same('description sans image intacte', '<p>rendu conservé</p>', $rendu($autre));

        $avant = $rendu($zup);
        $migration->up($connection);
        $test->same('relancer ne change rien', $avant, $rendu($zup));
    } finally {
        foreach ($ids as $id) {
            $connection->execute('DELETE FROM `torrents` WHERE `id` = :id', ['id' => $id]);
        }

        $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);
    }
};
