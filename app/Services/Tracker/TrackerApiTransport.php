<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Tracker;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\HttpClientInterface;
use AtlasTorrent\Core\Log\Logger;

/**
 * Transport HTTP vers l'API interne du tracker : URL de base, clé partagée
 * en en-tête, journalisation technique des échecs (chemin et statut, jamais
 * de contenu — Zero Log).
 */
final class TrackerApiTransport
{
    private const API_KEY_HEADER = 'X-API-Key';

    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly Logger $logger,
    ) {
    }

    /**
     * URL de base de l'API interne, sans slash final.
     */
    public function baseUrl(): string
    {
        return rtrim((string) $this->config->get('tracker.api.url', ''), '/');
    }

    /**
     * Le tracker est-il configuré ? Sans URL ni clé, aucun appel n'est tenté.
     */
    public function isConfigured(): bool
    {
        $url = $this->baseUrl();
        $key = (string) $this->config->get('tracker.api.key', '');

        return $url !== '' && $key !== '';
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function post(string $path, array $payload): bool
    {
        return $this->request('POST', $path, $payload)['ok'];
    }

    public function delete(string $path): bool
    {
        return $this->request('DELETE', $path, null)['ok'];
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{ok: bool, status: int, body: string}
     */
    public function request(string $method, string $path, ?array $payload): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'status' => 0, 'body' => ''];
        }

        $url = $this->baseUrl() . $path;
        $headers = [self::API_KEY_HEADER => (string) $this->config->get('tracker.api.key', '')];

        $result = match ($method) {
            'POST' => $this->http->post($url, $payload ?? [], $headers),
            'DELETE' => $this->http->delete($url, $headers),
            default => $this->http->get($url, $headers),
        };

        if (!$result['ok']) {
            // Technique uniquement : chemin et statut, jamais de contenu.
            $this->logger->warning('Appel API tracker échoué', [
                'method' => $method,
                'path' => $path,
                'status' => $result['status'],
            ]);
        }

        return $result;
    }
}
