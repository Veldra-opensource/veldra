<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Réglages de la page Donation.
 *
 * Page d'information pure : aucun paiement automatique, aucune donnée
 * bancaire ne transite par le site. L'administrateur y saisit les moyens de
 * don qu'il accepte (PayPal, virement, cryptomonnaies) ; la page les affiche
 * tels quels, chacun activable indépendamment. Un membre qui donne suit
 * ensuite les instructions hors du site.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Réglages de la page Donation (moyens de don configurables)';
    }

    public function up(Connection $connection): void
    {
        $settings = [
            ['donation.enabled', '0', 'boolean', 'donation', 1, 'Page Donation accessible aux membres'],
            ['donation.intro', '', 'string', 'donation', 1, 'Texte d\'introduction affiché en haut de la page'],

            ['donation.paypal_enabled', '0', 'boolean', 'donation', 1, 'Don par PayPal proposé'],
            ['donation.paypal_link', '', 'string', 'donation', 1, 'Lien PayPal.me ou bouton de don'],

            ['donation.bank_enabled', '0', 'boolean', 'donation', 1, 'Don par virement bancaire proposé'],
            ['donation.bank_holder', '', 'string', 'donation', 1, 'Titulaire du compte'],
            ['donation.bank_iban', '', 'string', 'donation', 1, 'IBAN'],
            ['donation.bank_bic', '', 'string', 'donation', 1, 'BIC / SWIFT'],

            ['donation.crypto_enabled', '0', 'boolean', 'donation', 1, 'Don en cryptomonnaie proposé'],
            ['donation.crypto_btc', '', 'string', 'donation', 1, 'Adresse Bitcoin (BTC)'],
            ['donation.crypto_eth', '', 'string', 'donation', 1, 'Adresse Ethereum (ETH)'],
            ['donation.crypto_usdt', '', 'string', 'donation', 1, 'Adresse USDT (préciser le réseau dans l\'intro)'],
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
                'donation.enabled', 'donation.intro',
                'donation.paypal_enabled', 'donation.paypal_link',
                'donation.bank_enabled', 'donation.bank_holder', 'donation.bank_iban', 'donation.bank_bic',
                'donation.crypto_enabled', 'donation.crypto_btc', 'donation.crypto_eth', 'donation.crypto_usdt'
            )",
        );
    }
};
