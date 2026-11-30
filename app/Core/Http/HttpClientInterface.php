<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/**
 * Contrat du client HTTP interne (appels serveur-à-serveur).
 *
 * Séparé de l'implémentation cURL pour pouvoir substituer un faux dans les
 * tests sans réseau, et une implémentation alternative en production.
 */
interface HttpClientInterface
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    public function post(string $url, array $payload, array $headers = []): array;

    /**
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    public function get(string $url, array $headers = []): array;

    /**
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    public function delete(string $url, array $headers = []): array;

    /**
     * Plusieurs GET menés de front.
     *
     * Interroger une liste de trackers un par un fait payer le délai d'attente
     * de chacun, et ce sont les muets qui coûtent le plus cher. Menées
     * ensemble, les requêtes ne coûtent plus que la plus lente.
     *
     * @param array<string, string> $urls URLs indexées par une clé libre.
     * @param array<string, string> $headers
     *
     * @return array<string, array{ok: bool, status: int, body: string}>
     *         Réponses sous les mêmes clés.
     */
    public function getMany(array $urls, array $headers = []): array;
}
