<?php

declare(strict_types=1);

use AtlasTorrent\Core\Bencode\BencodeEncoder;
use AtlasTorrent\Core\Http\HttpClientInterface;
use AtlasTorrent\Services\Torrent\PublicScrapeService;

/**
 * Scrape des trackers publics.
 *
 * Couvre la dérivation des URLs de scrape (avec ou sans convention
 * « announce »), la conservation de la passkey, le séparateur de query et
 * l'agrégation au maximum par métrique.
 */
return static function (TestRunner $test): void {
    $hash = 'ab' . str_repeat('cd', 19);

    $test->suite('Scrape des trackers publics');

    $fake = new class implements HttpClientInterface {
        public array $urls = [];

        public function get(string $url, array $headers = []): array
        {
            $this->urls[] = $url;

            if (str_contains($url, '?passkey=') && str_contains($url, 'info_hash=')) {
                $body = BencodeEncoder::encode(['files' => [
                    hex2bin('ab' . str_repeat('cd', 19)) => ['complete' => 5, 'incomplete' => 2, 'downloaded' => 11],
                ]]);
            } else {
                $body = '';
            }

            return ['ok' => $body !== '', 'status' => $body !== '' ? 200 : 404, 'body' => $body];
        }

        /**
         * Les requêtes groupées repassent par `get()` : le double n'a pas à
         * simuler le parallélisme pour que le service se comporte pareil.
         */
        public function getMany(array $urls, array $headers = []): array
        {
            $reponses = [];

            foreach ($urls as $clef => $url) {
                $reponses[$clef] = $this->get($url, $headers);
            }

            return $reponses;
        }

        public function post(string $url, array $data, array $headers = []): array
        {
            return ['ok' => false, 'status' => 405, 'body' => ''];
        }

        public function delete(string $url, array $headers = []): array
        {
            return ['ok' => false, 'status' => 405, 'body' => ''];
        }
    };

    $service = new PublicScrapeService($fake);

    // L'infohash binaire est encodé pour la query ; une URL qui porte déjà une
    // passkey doit être complétée par « & » et non par un second « ? ».
    $resultats = $service->scrape($hash, ['https://tracker.example.com/announce?passkey=abc']);

    $test->same('la passkey est conservée dans l’URL de scrape', 1, count($fake->urls));
    $test->assert(
        'le séparateur de query est bien un « & »',
        str_contains($fake->urls[0] ?? '', '?passkey=abc&info_hash='),
    );
    $test->same('les compteurs sont lus', 5, $resultats['seeders'] ?? -1);
    $test->same('les leechers sont lus', 2, $resultats['leechers'] ?? -1);
    $test->same('les téléchargements sont lus', 11, $resultats['completed'] ?? -1);

    $test->suite('Dérivation des URLs de scrape');

    $reflechi = new ReflectionMethod(PublicScrapeService::class, 'scrapeUrlsFor');
    $reflechi->setAccessible(true);

    $muet = new PublicScrapeService(new class implements HttpClientInterface {
        public function get(string $url, array $headers = []): array
        {
            return ['ok' => false, 'status' => 0, 'body' => ''];
        }

        /**
         * Les requêtes groupées repassent par `get()` : le double n'a pas à
         * simuler le parallélisme pour que le service se comporte pareil.
         */
        public function getMany(array $urls, array $headers = []): array
        {
            $reponses = [];

            foreach ($urls as $clef => $url) {
                $reponses[$clef] = $this->get($url, $headers);
            }

            return $reponses;
        }

        public function post(string $url, array $data, array $headers = []): array
        {
            return ['ok' => false, 'status' => 405, 'body' => ''];
        }

        public function delete(string $url, array $headers = []): array
        {
            return ['ok' => false, 'status' => 405, 'body' => ''];
        }
    });

    $test->same(
        'announce devient scrape en conservant la passkey',
        ['https://tracker.example.com/scrape?passkey=abc'],
        $reflechi->invoke($muet, 'https://tracker.example.com/announce?passkey=abc'),
    );
    $test->same(
        'announce.php devient scrape.php',
        ['https://t.example/scrape.php'],
        $reflechi->invoke($muet, 'https://t.example/announce.php'),
    );
    $test->same(
        'sans convention announce, on tente les variantes courantes',
        ['https://tracker.example.org/scrape', 'https://tracker.example.org/scrape.php'],
        $reflechi->invoke($muet, 'https://tracker.example.org/tracker.php'),
    );
    $test->same(
        'une URL sans chemin n’a pas de scrape dérivable',
        [],
        $reflechi->invoke($muet, 'https://tracker.example.com'),
    );
    $test->same(
        'un annonceur UDP est ignoré (le scrape est HTTP)',
        [],
        $reflechi->invoke($muet, 'udp://tracker.example.com:80/announce'),
    );

    $test->suite('Aggrégation et silence');

    $fake = new class implements HttpClientInterface {
        public array $appels = [];

        public function get(string $url, array $headers = []): array
        {
            $this->appels[] = $url;

            return ['ok' => false, 'status' => 0, 'body' => ''];
        }

        /**
         * Les requêtes groupées repassent par `get()` : le double n'a pas à
         * simuler le parallélisme pour que le service se comporte pareil.
         */
        public function getMany(array $urls, array $headers = []): array
        {
            $reponses = [];

            foreach ($urls as $clef => $url) {
                $reponses[$clef] = $this->get($url, $headers);
            }

            return $reponses;
        }

        public function post(string $url, array $data, array $headers = []): array
        {
            return ['ok' => false, 'status' => 405, 'body' => ''];
        }

        public function delete(string $url, array $headers = []): array
        {
            return ['ok' => false, 'status' => 405, 'body' => ''];
        }
    };

    $test->same(
        'aucune réponse ne renvoie null (compteurs précédents conservés)',
        null,
        (new PublicScrapeService($fake))->scrape($hash, ['https://tracker.example.com/announce']),
    );
};
