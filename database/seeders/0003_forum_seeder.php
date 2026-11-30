<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;

/**
 * Structure de départ du forum.
 *
 * Deux niveaux : catégories, puis forums. La structure est créée une seule
 * fois ; l'administration pourra l'enrichir plus tard. Les insertions sont
 * idempotentes (par slug) pour pouvoir relancer le seeder sans doublon.
 */
return static function (Connection $connection): int {
    $categories = [
        ['name' => 'Communauté', 'slug' => 'communaute', 'description' => 'Discussions entre membres du tracker.', 'position' => 10, 'forums' => [
            ['name' => 'Présentations', 'slug' => 'presentations', 'description' => 'Présentez-vous, la communauté vous accueille.', 'position' => 10],
            ['name' => 'Discussions générales', 'slug' => 'discussions', 'description' => 'Tout sujet libre et respectueux.', 'position' => 20],
            ['name' => 'Suggestions & retours', 'slug' => 'suggestions', 'description' => 'Proposez vos idées pour faire grandir Veldra.', 'position' => 30],
        ]],
        ['name' => 'Support', 'slug' => 'support', 'description' => 'Aide et entraide entre membres.', 'position' => 20, 'forums' => [
            ['name' => 'Débuter sur Veldra', 'slug' => 'debuter', 'description' => 'Tout comprendre : ratio, règles, fonctionnement.', 'position' => 10],
            ['name' => 'Aide & dépannage', 'slug' => 'aide', 'description' => 'Problèmes techniques, connexion, téléchargement.', 'position' => 20],
        ]],
        ['name' => 'Annonces', 'slug' => 'annonces', 'description' => 'La parole officielle du site.', 'position' => 30, 'forums' => [
            ['name' => 'Actualités', 'slug' => 'actualites', 'description' => 'Nouveautés, événements et maintenance.', 'position' => 10],
            ['name' => 'Règlement & bonnes pratiques', 'slug' => 'reglement', 'description' => 'Les règles de la maison et comment bien vivre ensemble.', 'position' => 20],
        ]],
    ];

    $count = 0;

    foreach ($categories as $index => $category) {
        $connection->execute(
            'INSERT INTO `forum_categories` (`name`, `slug`, `description`, `position`)
             VALUES (:name, :slug, :description, :position)
             ON DUPLICATE KEY UPDATE
                `name` = VALUES(`name`),
                `description` = VALUES(`description`),
                `position` = VALUES(`position`)',
            [
                'name' => $category['name'],
                'slug' => $category['slug'],
                'description' => $category['description'],
                'position' => $category['position'],
            ],
        );

        $categoryId = (int) $connection->scalar(
            'SELECT `id` FROM `forum_categories` WHERE `slug` = :slug',
            ['slug' => $category['slug']],
        );

        ++$count;

        foreach ($category['forums'] as $forum) {
            $connection->execute(
                'INSERT INTO `forum_forums` (`category_id`, `name`, `slug`, `description`, `position`)
                 VALUES (:category_id, :name, :slug, :description, :position)
                 ON DUPLICATE KEY UPDATE
                    `category_id` = VALUES(`category_id`),
                    `name` = VALUES(`name`),
                    `description` = VALUES(`description`),
                    `position` = VALUES(`position`)',
                [
                    'category_id' => $categoryId,
                    'name' => $forum['name'],
                    'slug' => $forum['slug'],
                    'description' => $forum['description'],
                    'position' => $forum['position'],
                ],
            );

            ++$count;
        }
    }

    return $count;
};
