<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Journal des décisions du staff.
 *
 * FEATURES.md — Modération : « historique des décisions ». Chaque acte de
 * modération ou d'administration laisse une trace minimale : qui, quoi, quand.
 * Ce n'est pas un historique comportemental des membres (Zero Log) mais la
 * traçabilité exigée par ANTI_ABUSE.md (« toutes les modifications sensibles
 * nécessitent une justification et un historique technique minimal »).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Journal des décisions du staff';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `moderation_log` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,

                -- Auteur de la décision.
                `staff_id` INT UNSIGNED NOT NULL,

                -- Action normalisée, ex. "report.handled", "torrent.approved",
                -- "warning.issued", "restriction.set".
                `action` VARCHAR(50) NOT NULL,

                -- Objet visé quand il existe (signalement, torrent, membre…).
                `target_type` VARCHAR(30) NULL,
                `target_id` INT UNSIGNED NULL,

                -- Contexte lisible : ce que la décision retient (pseudo visé,
                -- motif), jamais de contenu utilisateur long.
                `detail` VARCHAR(255) NULL,

                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

                PRIMARY KEY (`id`),
                KEY `idx_modlog_created` (`created_at`),
                KEY `idx_modlog_staff` (`staff_id`, `created_at`),
                KEY `idx_modlog_target` (`target_type`, `target_id`),

                CONSTRAINT `fk_modlog_staff`
                    FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `moderation_log`');
    }
};
