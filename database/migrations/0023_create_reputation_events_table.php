<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Registre des mouvements de réputation.
 *
 * `users.reputation` était un simple compteur incrémenté à chaque réaction :
 * impossible de savoir d'où venaient les points, et surtout impossible de les
 * reprendre. La suppression d'un message effaçait ses réactions en cascade mais
 * laissait les points acquis — le compteur et la réalité divergeaient
 * définitivement.
 *
 * Chaque mouvement est désormais une ligne. Le compteur devient un agrégat que
 * l'on peut recalculer à tout moment, et le profil peut expliquer un score
 * plutôt que de l'asséner.
 *
 * L'unicité (bénéficiaire, acteur, motif, sujet) rend l'attribution idempotente :
 * réagir deux fois au même message ne peut pas rapporter deux fois.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Registre des mouvements de réputation';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `reputation_events` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Bénéficiaire du mouvement.
                `user_id` INT UNSIGNED NOT NULL,

                -- Auteur du geste. NULL pour un ajustement du staff ou un
                -- mouvement automatique.
                `actor_id` INT UNSIGNED NULL,

                `delta` SMALLINT NOT NULL,
                `reason` VARCHAR(40) NOT NULL,

                -- Objet concerné : "forum_post" et son identifiant, par exemple.
                `subject_type` VARCHAR(30) NULL,
                `subject_id` INT UNSIGNED NULL,

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_reputation_event` (`user_id`, `actor_id`, `reason`, `subject_type`, `subject_id`),
                KEY `idx_reputation_user` (`user_id`, `created_at`),
                KEY `idx_reputation_subject` (`subject_type`, `subject_id`),

                -- Le geste disparaît avec le compte qui l\'a posé ; le score du
                -- bénéficiaire est alors recalculé depuis le registre.
                KEY `idx_reputation_actor` (`actor_id`, `user_id`, `created_at`),

                CONSTRAINT `fk_reputation_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_reputation_actor`
                    FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // Reprise de l'existant : les réactions déjà posées deviennent des
        // mouvements, pour que le registre parte complet plutôt que de faire
        // disparaître la réputation acquise.
        $connection->execute(
            'INSERT IGNORE INTO `reputation_events`
                (`user_id`, `actor_id`, `delta`, `reason`, `subject_type`, `subject_id`, `created_at`)
             SELECT p.`author_id`, r.`user_id`, 1, "forum.reaction", "forum_post", r.`post_id`, r.`created_at`
             FROM `forum_post_reactions` r
             JOIN `forum_posts` p ON p.`id` = r.`post_id`
             WHERE p.`author_id` <> r.`user_id`'
        );

        // Le compteur est réaligné sur le registre : c'est lui qui fait foi
        // désormais.
        $connection->execute(
            'UPDATE `users` u
             SET u.`reputation` = COALESCE((
                 SELECT SUM(e.`delta`) FROM `reputation_events` e WHERE e.`user_id` = u.`id`
             ), 0)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `reputation_events`');
    }
};
