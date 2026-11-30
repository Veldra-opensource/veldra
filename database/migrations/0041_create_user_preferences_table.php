<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Préférences par membre.
 *
 * Table clé/valeur plutôt qu'une colonne par réglage : ajouter une préférence
 * ne demande alors ni migration ni déploiement du schéma, et un compte qui n'a
 * jamais touché à ses réglages n'occupe aucune ligne.
 *
 * La valeur par défaut n'est jamais écrite : elle vit dans le code
 * (PreferenceService). Une ligne signifie donc « ce membre a choisi », ce qui
 * permet de changer un défaut sans écraser les choix explicites.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Préférences des membres';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `user_preferences` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `key` VARCHAR(50) NOT NULL,
                `value` VARCHAR(190) NOT NULL,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_preference` (`user_id`, `key`),
                CONSTRAINT `fk_preferences_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `user_preferences`');
    }
};
