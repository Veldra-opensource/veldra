<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Services\Donation\StripeClient;

/**
 * Validation de la signature des webhooks Stripe.
 *
 * Le webhook est la seule source de vérité d'un paiement par carte : une
 * signature acceptée à tort ferait créditer un don jamais versé, une signature
 * rejetée à tort ferait perdre un paiement réel. L'algorithme (HMAC-SHA256 sur
 * `{horodatage}.{corps}`) suit la documentation Stripe, sans dépendance externe.
 */
return static function (TestRunner $test): void {
    $test->suite('Webhook Stripe — signature');

    $secret = 'whsec_0123456789abcdef';
    $logger = new Logger(sys_get_temp_dir());

    $config = new Config('');
    $config->set('donation.stripe.webhook_secret', $secret);
    $stripe = new StripeClient($config, $logger);

    $payload = '{"id":"evt_test","type":"checkout.session.completed"}';
    $timestamp = (string) time();
    $signature = static fn (string $ts, string $body): string => hash_hmac('sha256', $ts . '.' . $body, $secret);

    // Signature valide : horodatage courant et HMAC correct.
    $test->assert(
        'signature valide acceptée',
        $stripe->verifyWebhookSignature($payload, 't=' . $timestamp . ',v1=' . $signature($timestamp, $payload)),
    );

    // Rotation de secret : plusieurs v1=, une seule bonne suffit.
    $test->assert(
        'une signature parmi plusieurs suffit',
        $stripe->verifyWebhookSignature($payload, 't=' . $timestamp . ',v1=' . str_repeat('0', 64) . ',v1=' . $signature($timestamp, $payload)),
    );

    // HMAC erroné.
    $test->assert(
        'signature erronée rejetée',
        !$stripe->verifyWebhookSignature($payload, 't=' . $timestamp . ',v1=' . str_repeat('0', 64)),
    );

    // En-tête mal formé : pas de signature v1.
    $test->assert(
        'en-tête sans signature rejeté',
        !$stripe->verifyWebhookSignature($payload, 't=' . $timestamp),
    );

    // Rejeu : un horodatage trop ancien ne prouve plus rien.
    $oldTimestamp = (string) (time() - 600);
    $test->assert(
        'horodatage trop ancien rejeté',
        !$stripe->verifyWebhookSignature($payload, 't=' . $oldTimestamp . ',v1=' . $signature($oldTimestamp, $payload)),
    );

    // Secret absent : rien n'est jamais accepté.
    $noSecretConfig = new Config('');
    $noSecretConfig->set('donation.stripe.webhook_secret', '');
    $noSecretStripe = new StripeClient($noSecretConfig, $logger);
    $test->assert(
        'sans secret, tout est refusé',
        !$noSecretStripe->verifyWebhookSignature($payload, 't=' . $timestamp . ',v1=' . $signature($timestamp, $payload)),
    );
};
