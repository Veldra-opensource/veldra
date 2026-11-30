<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Moyens de don supplémentaires : plateforme externe et deux cryptomonnaies.
 *
 * Complète la migration 0089 sans y toucher (déjà jouée) : une plateforme
 * générique (Ko-fi, Liberapay, Patreon…) dont le nom et le lien sont saisis
 * par l'administration, et deux adresses crypto de plus (Litecoin, Monero).
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Moyens de don supplémentaires (plateforme externe, Litecoin, Monero)';
    }

    public function up(Connection $connection): void
    {
        $settings = [
            ['donation.platform_enabled', '0', 'boolean', 'donation', 1, 'Don via une plateforme externe proposé'],
            ['donation.platform_name', '', 'string', 'donation', 1, 'Nom de la plateforme (ex. Ko-fi, Liberapay, Patreon)'],
            ['donation.platform_link', '', 'string', 'donation', 1, 'Lien vers la page de don sur la plateforme'],

            ['donation.crypto_ltc', '', 'string', 'donation', 1, 'Adresse Litecoin (LTC)'],
            ['donation.crypto_xmr', '', 'string', 'donation', 1, 'Adresse Monero (XMR)'],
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
        $connection->execute(
            "DELETE FROM `settings` WHERE `key` IN (
                'donation.platform_enabled', 'donation.platform_name', 'donation.platform_link',
                'donation.crypto_ltc', 'donation.crypto_xmr'
            )",
        );
    }
};
