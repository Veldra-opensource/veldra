<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Suivi de lecture des sujets du forum.
 *
 * Le forum n'avait aucune notion de « déjà lu » : un membre qui revenait devait
 * comparer les dates de tête pour deviner ce qui avait bougé. C'est pourtant la
 * fonction qu'on attend le plus d'un forum, et celle qui fait revenir.
 *
 * Le pointeur est un identifiant de message et non une date : les identifiants
 * sont strictement croissants, là où deux messages publiés dans la même seconde
 * rendraient une comparaison de dates ambiguë. Même mécanique que la messagerie.
 *
 * Aucune ligne n'est créée tant qu'un sujet n'a pas été ouvert : un sujet jamais
 * visité est simplement non lu, ce qui évite d'écrire autant de lignes que de
 * couples membre × sujet.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Suivi de lecture des sujets du forum';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `forum_topic_reads` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `topic_id` INT UNSIGNED NOT NULL,
                `last_read_post_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `read_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_topic_read` (`user_id`, `topic_id`),
                KEY `idx_topic_reads_topic` (`topic_id`),
                CONSTRAINT `fk_topic_reads_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_topic_reads_topic`
                    FOREIGN KEY (`topic_id`) REFERENCES `forum_topics` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `forum_topic_reads`');
    }
};
