<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Log\Logger;

/**
 * Appels directs à l'API REST de Stripe, sans SDK.
 *
 * Un composant de plus dans `composer.json` pour quelques appels HTTP aurait
 * été disproportionné (CLAUDE.md — aucune dépendance superflue) : l'API de
 * Stripe est un formulaire `application/x-www-form-urlencoded` classique,
 * authentifié par un en-tête `Authorization`, que `http_build_query()` sait
 * déjà encoder correctement (tableaux imbriqués compris). `HttpClient`
 * (Core/Http) n'est pas réutilisé ici : il impose un corps JSON, que l'API de
 * Stripe n'accepte pas pour la création d'une session.
 *
 * La vérification de signature des webhooks suit l'algorithme documenté par
 * Stripe (HMAC-SHA256 sur `{timestamp}.{payload}`) : aucune bibliothèque ne
 * fait mieux qu'un `hash_hmac()` natif pour cette seule opération.
 */
final class StripeClient
{
    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger,
    ) {
    }

    public function enabled(): bool
    {
        return $this->secretKey() !== '';
    }

    /**
     * Crée une session de paiement Stripe Checkout et renvoie son identifiant
     * et l'URL de redirection, ou null si l'appel échoue.
     *
     * @param array<string, mixed> $params Champs Stripe (line_items, mode,
     *        success_url, cancel_url, metadata…), déjà mis en forme par
     *        l'appelant.
     * @return array{id: string, url: string}|null
     */
    public function createCheckoutSession(array $params): ?array
    {
        $response = $this->request('POST', '/checkout/sessions', $params);

        if ($response === null || !isset($response['id'], $response['url'])) {
            return null;
        }

        return ['id' => (string) $response['id'], 'url' => (string) $response['url']];
    }

    /**
     * Vérifie la signature d'un webhook Stripe.
     *
     * Le format de l'en-tête `Stripe-Signature` est `t=<horodatage>,v1=<hmac>`
     * (éventuellement plusieurs `v1=` lors d'une rotation de secret) : la
     * charge utile signée est `{horodatage}.{corps brut}`, jamais le corps
     * seul — sans l'horodatage, un webhook capturé resterait rejouable
     * indéfiniment.
     */
    public function verifyWebhookSignature(string $payload, string $signatureHeader): bool
    {
        $secret = $this->webhookSecret();

        if ($secret === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        // Une signature trop ancienne ne prouve plus rien : elle protège
        // contre le rejeu d'une requête interceptée.
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    private function secretKey(): string
    {
        return (string) $this->config->get('donation.stripe.secret_key', '');
    }

    private function webhookSecret(): string
    {
        return (string) $this->config->get('donation.stripe.webhook_secret', '');
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    private function request(string $method, string $path, array $params = []): ?array
    {
        $secret = $this->secretKey();

        if ($secret === '') {
            return null;
        }

        $base = (string) $this->config->get('donation.stripe.api_base', 'https://api.stripe.com/v1');
        $ch = curl_init($base . $path);

        if ($ch === false) {
            return null;
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $secret],
            CURLOPT_CUSTOMREQUEST => $method,
        ];

        if ($method === 'POST') {
            $options[CURLOPT_POSTFIELDS] = http_build_query($params);
        }

        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $error !== '') {
            $this->logger->error('Appel Stripe échoué', ['path' => $path, 'error' => $error]);

            return null;
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->logger->error('Réponse Stripe illisible', ['path' => $path, 'status' => $status]);

            return null;
        }

        if ($status < 200 || $status >= 300) {
            $this->logger->error('Stripe a refusé la requête', [
                'path' => $path,
                'status' => $status,
                'type' => $decoded['error']['type'] ?? 'inconnu',
            ]);

            return null;
        }

        return $decoded;
    }
}
