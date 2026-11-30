<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Services\Donation\DonationWebhookService;

/**
 * Point d'entrée du webhook Stripe : `/webhooks/stripe`.
 *
 * Public par nécessité — Stripe l'appelle depuis ses propres serveurs, sans
 * session ni jeton CSRF (exempté dans VerifyCsrfToken et
 * RequireAuthentication). L'authenticité de l'appel est prouvée par la
 * signature du corps, vérifiée avant toute lecture (DonationWebhookService).
 *
 * Le corps est lu à même `php://input`, jamais reconstruit depuis un tableau
 * décodé : la signature porte sur les octets exacts envoyés par Stripe, un
 * ré-encodage JSON ne les reproduirait pas fidèlement.
 */
final class DonationWebhookController
{
    public function __construct(
        private readonly DonationWebhookService $webhook,
    ) {
    }

    public function handle(): Response
    {
        $payload = (string) file_get_contents('php://input');
        $signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

        if (!is_string($signature) || $signature === '') {
            return new Response('', 400);
        }

        $ok = $this->webhook->handle($payload, $signature);

        return new Response('', $ok ? 200 : 400);
    }
}
