<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/**
 * Client HTTP minimal, basé sur cURL.
 *
 * Sert exclusivement les appels serveur-à-serveur (API interne du tracker).
 * Réponse immuable : statut, corps, statut d'échec réseau. Aucune donnée
 * sensible ne doit être journalisée par l'appelant.
 */
final class HttpClient implements HttpClientInterface
{
    /** Connexions simultanées au maximum, tous hôtes confondus. */
    private const MAX_PARALLELE = 20;

    public function __construct(private readonly float $timeout = 3.0)
    {
    }

    /**
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    public function post(string $url, array $payload, array $headers = []): array
    {
        return $this->request('POST', $url, $payload, $headers);
    }

    /**
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    public function get(string $url, array $headers = []): array
    {
        return $this->request('GET', $url, null, $headers);
    }

    /**
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    public function delete(string $url, array $headers = []): array
    {
        return $this->request('DELETE', $url, null, $headers);
    }

    /**
     * Plusieurs GET menés de front, via le multiplexage de cURL.
     *
     * Le parallélisme est borné : une centaine de connexions simultanées vers
     * une poignée d'hôtes ressemblerait à une attaque vue de leur côté, et
     * n'irait pas plus vite pour autant.
     *
     * @param array<string, string> $urls
     * @param array<string, string> $headers
     * @return array<string, array{ok: bool, status: int, body: string}>
     */
    public function getMany(array $urls, array $headers = []): array
    {
        if ($urls === []) {
            return [];
        }

        $entetes = array_map(
            static fn (string $nom, string $valeur): string => $nom . ': ' . $valeur,
            array_keys($headers),
            array_values($headers),
        );

        $resultats = [];

        foreach (array_chunk($urls, self::MAX_PARALLELE, true) as $lot) {
            $multi = curl_multi_init();
            $poignees = [];

            foreach ($lot as $clef => $url) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT_MS => (int) ($this->timeout * 1000),
                    CURLOPT_CONNECTTIMEOUT_MS => (int) ($this->timeout * 1000),
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_HTTPHEADER => $entetes,
                ]);

                curl_multi_add_handle($multi, $ch);
                $poignees[$clef] = $ch;
            }

            do {
                $etat = curl_multi_exec($multi, $actives);

                if ($actives) {
                    curl_multi_select($multi, 0.5);
                }
            } while ($actives && $etat === CURLM_OK);

            foreach ($poignees as $clef => $ch) {
                $corps = curl_multi_getcontent($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

                $resultats[$clef] = [
                    'ok' => $code >= 200 && $code < 300,
                    'status' => $code,
                    'body' => is_string($corps) ? $corps : '',
                ];

                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);
            }

            curl_multi_close($multi);
        }

        return $resultats;
    }

    /**
     * @param array<string, mixed>|null $payload
     * @param array<string, string> $headers
     * @return array{ok: bool, status: int, body: string}
     */
    private function request(string $method, string $url, ?array $payload, array $headers): array
    {
        $curl = curl_init($url);

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int) ($this->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($this->timeout * 1000),
            CURLOPT_FOLLOWLOCATION => false,

            // Explicite plutôt qu'hérité : ce sont les valeurs par défaut de
            // cURL, mais elles se désactivent depuis php.ini, et le site et le
            // tracker peuvent être sur deux machines distantes — la clé d'API
            // traverse alors le réseau public à chaque appel.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,

        ];

        // Bornage des protocoles : la constante n'existe qu'à partir de
        // libcurl 7.85, et le conteneur de déploiement peut être plus ancien.
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        }

        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers['Content-Type'] = 'application/json';
        }

        if ($headers !== []) {
            $options[CURLOPT_HTTPHEADER] = array_map(
                static fn (string $name, string $value): string => $name . ': ' . $value,
                array_keys($headers),
                array_values($headers),
            );
        }

        curl_setopt_array($curl, $options);

        $body = curl_exec($curl);

        if ($body === false) {
            curl_close($curl);

            return ['ok' => false, 'status' => 0, 'body' => ''];
        }

        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'body' => (string) $body];
    }
}
