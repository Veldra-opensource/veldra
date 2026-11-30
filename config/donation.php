<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Boutique de dons : ce qui relève du déploiement, jamais de l'administration
 * web (SECURITY.md — aucun secret en base). L'activation et la clé publique
 * Stripe, elles, sont dans `settings` (`donation.stripe_enabled`,
 * `donation.stripe_publishable_key`) : sans risque, faites pour être vues.
 */
return [
    'stripe' => [
        'secret_key' => Env::get('STRIPE_SECRET_KEY', ''),
        'webhook_secret' => Env::get('STRIPE_WEBHOOK_SECRET', ''),
        'api_base' => 'https://api.stripe.com/v1',
    ],
];
