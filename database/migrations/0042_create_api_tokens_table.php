<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Jetons d'API personnels.
 *
 * FEATURES.md prévoit une API REST ouverte aux applications externes ; sans
 * jeton, aucune application ne peut s'authentifier autrement qu'en réclamant
 * le mot de passe du membre — ce qui serait exactement ce qu'il ne faut pas.
 *
 * Le jeton n'est stocké que haché. Contrairement aux mots de passe, le hachage
 * est rapide (SHA-256) : il doit être retrouvé à chaque requête d'API, ce
 * qu'Argon2id rendrait impraticable. Le compromis tient parce qu'un jeton est
 * un secret long et aléatoire, pas un mot de passe choisi par un humain.
 *
 * `prefix` conserve les premiers caractères en clair : c'est ce qui permet au
 * membre de reconnaître lequel de ses jetons il révoque.
 *
 * Aucune trace d'usage n'est conservée (Zero Log) : ni date de dernier appel,
 * ni adresse. Un jeton compromis se révoque, il ne se surveille pas.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Jetons d’API personnels';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `api_tokens` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `name` VARCHAR(60) NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `prefix` CHAR(8) NOT NULL,
                `revoked_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_api_token_hash` (`token_hash`),
                KEY `idx_api_tokens_user` (`user_id`, `revoked_at`),
                CONSTRAINT `fk_api_tokens_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `api_tokens`');
    }
};
