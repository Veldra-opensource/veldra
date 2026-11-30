<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Demandes d'aide déposées depuis la page de connexion.
 *
 * Dernier recours de qui a perdu à la fois son mot de passe et son code secret,
 * et ne dispose d'aucun code de récupération : sans adresse email, le site n'a
 * aucun moyen de le joindre. Il laisse donc lui-même une adresse de contact,
 * que le staff utilisera hors du site.
 *
 * Cette adresse est la seule du projet, et c'est une exception assumée à
 * FEATURES.md : elle n'est jamais rattachée à un compte, elle n'ouvre aucune
 * session, elle ne sert qu'à répondre à cette demande précise. Le staff la
 * supprime en clôturant.
 *
 * La demande n'est **pas** une preuve : elle ouvre une conversation, elle
 * n'ouvre pas un compte. Ce qui vaudra preuve — historique de partage, torrents
 * publiés, échanges connus — reste à l'appréciation du staff.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Demandes d’aide à la connexion';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `support_requests` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `username` VARCHAR(32) NOT NULL,
                `contact_email` VARCHAR(190) NOT NULL,
                `last_seen` VARCHAR(190) NULL,
                `message` TEXT NULL,
                `status` ENUM(\'open\', \'handled\', \'rejected\') NOT NULL DEFAULT \'open\',
                `handled_by` INT UNSIGNED NULL,
                `handled_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_support_status` (`status`, `created_at`),
                CONSTRAINT `fk_support_handler` FOREIGN KEY (`handled_by`)
                    REFERENCES `users` (`id`) ON DELETE SET NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `support_requests`');
    }
};
