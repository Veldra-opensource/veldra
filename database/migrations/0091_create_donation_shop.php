<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Boutique de dons : offres configurées par l'administration, dons réels.
 *
 * Deux parcours, une seule table de suivi :
 *   - carte (Stripe) : le paiement se confirme seul via webhook, l'avantage
 *     est accordé automatiquement ;
 *   - crypto / virement : le membre déclare son don, un membre du staff le
 *     valide après vérification, l'avantage n'est accordé qu'à ce moment-là.
 *
 * Aucune offre ne touche aux sanctions (ANTI_ABUSE.md — « un don ne protège
 * pas contre les règles ») : les avantages vendables sont des points bonus,
 * du freeleech personnel, une invitation ou un badge — la même monnaie
 * d'échange que la boutique à points, payée en argent réel plutôt qu'en
 * points accumulés.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Boutique de dons : offres et suivi des dons (carte automatisée, crypto/virement validés par le staff)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE `donation_offers` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(80) NOT NULL,
                `description` VARCHAR(255) NOT NULL DEFAULT \'\',
                `price_cents` INT UNSIGNED NOT NULL,
                `currency` CHAR(3) NOT NULL DEFAULT \'EUR\',
                `allow_custom_amount` TINYINT(1) NOT NULL DEFAULT 0,
                `reward_type` ENUM(\'bonus_points\', \'freeleech_days\', \'invite\', \'badge\', \'none\') NOT NULL DEFAULT \'none\',
                `reward_value` INT UNSIGNED NOT NULL DEFAULT 0,
                `position` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_donation_offers_active` (`is_active`, `position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE `donations` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `offer_id` INT UNSIGNED NULL,
                `amount_cents` INT UNSIGNED NOT NULL,
                `currency` CHAR(3) NOT NULL DEFAULT \'EUR\',
                `method` ENUM(\'card\', \'crypto\', \'bank\') NOT NULL,
                `status` ENUM(\'pending\', \'completed\', \'rejected\', \'cancelled\') NOT NULL DEFAULT \'pending\',
                `reference` VARCHAR(255) NULL,
                `stripe_session_id` VARCHAR(255) NULL,
                `reward_applied_at` DATETIME NULL,
                `validated_by` INT UNSIGNED NULL,
                `validated_at` DATETIME NULL,
                `rejection_reason` VARCHAR(255) NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_donations_stripe_session` (`stripe_session_id`),
                KEY `idx_donations_user` (`user_id`, `created_at`),
                KEY `idx_donations_status` (`status`, `method`),
                CONSTRAINT `fk_donations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_donations_offer` FOREIGN KEY (`offer_id`) REFERENCES `donation_offers` (`id`) ON DELETE SET NULL,
                CONSTRAINT `fk_donations_validator` FOREIGN KEY (`validated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // La clé secrète Stripe et le secret de signature du webhook restent
        // en .env (SECURITY.md — jamais de secret en base) : seuls
        // l'activation et la clé publique, sans valeur sensible, se règlent
        // depuis l'administration.
        $settings = [
            ['donation.stripe_enabled', '0', 'boolean', 'donation', 1, 'Don par carte bancaire proposé (Stripe)'],
            ['donation.stripe_publishable_key', '', 'string', 'donation', 1, 'Clé publique Stripe (pk_...)'],
        ];

        foreach ($settings as [$key, $value, $type, $group, $public, $description]) {
            $connection->execute(
                'INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
                 VALUES (:key, :value, :type, :group, :public, :description)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
                [
                    'key' => $key,
                    'value' => $value,
                    'type' => $type,
                    'group' => $group,
                    'public' => $public,
                    'description' => $description,
                ],
            );
        }
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `donations`');
        $connection->execute('DROP TABLE IF EXISTS `donation_offers`');
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` IN ('donation.stripe_enabled', 'donation.stripe_publishable_key')",
        );
    }
};
