<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;

/**
 * Teams de démonstration et rattachement de torrents.
 *
 * Idempotent : les teams sont identifiées par leur slug (clé unique). Les
 * adhésions sont insérées en INSERT IGNORE (clé composite), le rattachement
 * des torrents repose sur l'info_hash déterministe de 0010.
 */
return static function (Connection $connection): int {
    // Données et comptes de démonstration : jamais en production.
    if (Env::get('APP_ENV', 'production') === 'production') {
        return 0;
    }

    $uploader = $connection->scalar('SELECT `id` FROM `users` ORDER BY `id` LIMIT 1');

    if ($uploader === null) {
        return 0;
    }

    $uploader = (int) $uploader;

    $teams = [
        [
            'name' => 'Team Films 4K',
            'slug' => 'films-4k',
            'description' => 'Les passionnés de vidéo 4K et de masters restaurés.',
            'color' => '#4f7cff',
        ],
        [
            'name' => 'Musique Lossless',
            'slug' => 'musique-lossless',
            'description' => 'FLAC, WAV et rips vinyle : la musique sans perte.',
            'color' => '#2ecc71',
        ],
        [
            'name' => 'Linux France',
            'slug' => 'linux-france',
            'description' => 'Distributions, logiciels libres et tutoriels en français.',
            'color' => '#f5a524',
        ],
    ];

    $teamIds = [];

    foreach ($teams as $team) {
        $connection->execute(
            'INSERT INTO `teams` (`name`, `slug`, `description`, `color`, `created_by`)
             VALUES (:name, :slug, :description, :color, :created_by)
             ON DUPLICATE KEY UPDATE
                `name` = VALUES(`name`),
                `description` = VALUES(`description`),
                `color` = VALUES(`color`)',
            [
                'name' => $team['name'],
                'slug' => $team['slug'],
                'description' => $team['description'],
                'color' => $team['color'],
                'created_by' => $uploader,
            ],
        );

        $teamIds[$team['slug']] = (int) $connection->scalar(
            'SELECT `id` FROM `teams` WHERE `slug` = :slug',
            ['slug' => $team['slug']],
        );
    }

    // L'uploader de démonstration dirige la première team, qui sert aussi de
    // vitrine (ses torrents sont rattachés ci-dessous).
    $connection->execute(
        'INSERT IGNORE INTO `team_members` (`team_id`, `user_id`, `role`)
         VALUES (:team_id, :user_id, \'leader\')',
        ['team_id' => $teamIds['films-4k'], 'user_id' => $uploader],
    );

    // Les autres utilisateurs existants deviennent membres de la première
    // team, sauf si une adhésion existe déjà.
    $users = $connection->select('SELECT `id` FROM `users` ORDER BY `id`');

    foreach ($users as $user) {
        $userId = (int) $user['id'];

        if ($userId === $uploader) {
            continue;
        }

        $connection->execute(
            'INSERT IGNORE INTO `team_members` (`team_id`, `user_id`, `role`)
             VALUES (:team_id, :user_id, \'member\')',
            ['team_id' => $teamIds['films-4k'], 'user_id' => $userId],
        );
    }

    // Rattachement de torrents existants par info_hash (même clé que 0006).
    $attachments = [
        'films-4k' => [
            'Dune — Deuxième partie (2024) 1080p BLURAY VFF',
            'Les Bronzés — Le film 4K Remasterisé',
            'Silly Symphonies — Compilation Walt Disney 1929-1939',
        ],
        'musique-lossless' => [
            'Pink Floyd — The Dark Side of the Moon FLAC',
            'Trompette, cuivres et jazz — Atelier de mixage',
        ],
        'linux-france' => [
            'Ubuntu Studio 24.04 LTS — AMD64',
        ],
    ];

    foreach ($attachments as $slug => $titles) {
        foreach ($titles as $title) {
            $connection->execute(
                'UPDATE `torrents` SET `team_id` = :team_id WHERE `info_hash` = :hash',
                ['team_id' => $teamIds[$slug], 'hash' => sha1('atlastorrent-seed-' . $title)],
            );
        }
    }

    // Le fondateur devient responsable de sa team : sans lui, une team
    // n'aurait ni membre ni responsable à afficher.
    $connection->execute(
        'INSERT IGNORE INTO `team_members` (`team_id`, `user_id`, `role`)
         SELECT t.`id`, t.`created_by`, "leader"
         FROM `teams` t WHERE t.`created_by` IS NOT NULL'
    );

    return count($teamIds);
};
