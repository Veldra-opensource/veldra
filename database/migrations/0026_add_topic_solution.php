<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Meilleure réponse d'un sujet.
 *
 * Complément naturel de la réaction « Utile » : celle-ci dit qu'un message a
 * aidé, la solution dit lequel a réglé le problème. C'est l'auteur du sujet qui
 * tranche — lui seul sait ce qui l'a débloqué.
 *
 * ON DELETE SET NULL : supprimer le message retire la distinction sans effacer
 * le sujet, qui reste lisible.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Meilleure réponse des sujets';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `forum_topics`
             ADD COLUMN `solution_post_id` INT UNSIGNED NULL AFTER `is_locked`,
             ADD KEY `idx_topics_solution` (`solution_post_id`),
             ADD CONSTRAINT `fk_topics_solution`
                FOREIGN KEY (`solution_post_id`) REFERENCES `forum_posts` (`id`) ON DELETE SET NULL'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `forum_topics`
             DROP FOREIGN KEY `fk_topics_solution`,
             DROP KEY `idx_topics_solution`,
             DROP COLUMN `solution_post_id`'
        );
    }
};
