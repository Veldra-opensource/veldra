<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Roue de la fortune quotidienne et succès exclusifs de l'application mobile.
 *
 * `mobile_wheel` ne garde qu'une ligne par membre : le jour du dernier tour,
 * la série en cours et le nombre de tours. Aucun historique des gains (Zero
 * Log) ; les points passent par le registre `bonus_events` comme tout gain,
 * l'upload par `upload_credits`, le freeleech par `users.freeleech_until`.
 *
 * `mobile_counters` tient des compteurs agrégés (par exemple les réactions
 * posées depuis l'application) qui servent de critères aux succès.
 *
 * Les succès sont des badges sans règle automatique (`rule` NULL) : ils
 * s'affichent sur le profil avec les autres, et c'est MobileAchievementService
 * qui les décerne, uniquement depuis les routes de l'application.
 */
return new class implements Migration {
    private const BADGES = [
        // slug, nom, description, icône, couleur, position
        ['mobile_first_login', 'Dans la poche', 'S’est connecté depuis l’application mobile.', 'sparkle', '#4f7cff', 960],
        ['mobile_qr_login', 'Sans clavier', 'S’est connecté à l’application par QR code.', 'lock', '#4fb3ff', 961],
        ['mobile_chat_reactions', 'Réactif', 'A posé 10 réactions dans le chat depuis l’application.', 'thumbs-up', '#ff6fa8', 962],
        ['mobile_wheel_first', 'Premier tour', 'A tourné la roue de la fortune de l’application.', 'star', '#f5b942', 963],
        ['mobile_wheel_streak', 'Fidèle au poste', 'A tourné la roue 7 jours d’affilée.', 'clock', '#f59342', 964],
        ['mobile_wheel_jackpot', 'Coup de chance', 'A gagné un freeleech de 24 h à la roue.', 'crown', '#ffd700', 965],
        ['mobile_second_chance', 'Deuxième souffle', 'A gagné une partie grâce à la seconde chance mobile.', 'target', '#3ecf8e', 966],
    ];

    public function description(): string
    {
        return 'Roue de la fortune et succès de l’application mobile';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `mobile_wheel` (
                `user_id` INT UNSIGNED NOT NULL,
                `last_spin_on` DATE NOT NULL,
                `streak` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                `spins` INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `mobile_counters` (
                `user_id` INT UNSIGNED NOT NULL,
                `metric` VARCHAR(30) NOT NULL,
                `value` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`user_id`, `metric`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        foreach (self::BADGES as [$slug, $name, $description, $icon, $color, $position]) {
            $connection->execute(
                'INSERT INTO `badges` (`slug`, `name`, `description`, `icon`, `color`, `rule`, `threshold`, `reward_points`, `position`)
                 VALUES (:slug, :name, :description, :icon, :color, NULL, 0, 0, :position)
                 ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`)',
                [
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'icon' => $icon,
                    'color' => $color,
                    'position' => $position,
                ],
            );
        }

        $connection->execute(
            "INSERT INTO `settings` (`key`, `value`, `type`, `group`, `is_public`, `description`)
             VALUES ('mobile.wheel_enabled', '1', 'boolean', 'mobile', 0, 'Roue de la fortune quotidienne dans l’application')
             ON DUPLICATE KEY UPDATE `key` = `key`",
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS `mobile_wheel`');
        $connection->execute('DROP TABLE IF EXISTS `mobile_counters`');
        $connection->execute("DELETE FROM `badges` WHERE `slug` LIKE 'mobile\\_%'");
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'mobile.wheel_enabled'");
    }
};
