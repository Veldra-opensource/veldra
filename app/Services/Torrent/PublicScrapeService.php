<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Core\Bencode\BencodeDecoder;
use AtlasTorrent\Core\Http\HttpClientInterface;

/**
 * Interroge les trackers publics d'un torrent pour ses compteurs de swarm.
 *
 * Chaque URL d'annonce est transformée en URL de scrape (le chemin annonce le
 * plus souvent son équivalent scrape) et interrogée avec l'infohash binaire du
 * torrent. Les réponses sont bencodées et déchiffrées par le décodeur du Core.
 *
 * Best effort : un tracker qui ne répond pas ou ne connaît pas le hash est
 * simplement ignoré. Si aucun ne répond, `scrape()` retourne null et la tâche
 * garde les compteurs précédents — jamais zéro au lieu d'une absence de
 * réponse. Aucune donnée de contenu n'est journalisée (Zero Log).
 */
final class PublicScrapeService
{
    public function __construct(
        private readonly HttpClientInterface $http,
        // Optionnel : les jeux de tests construisent ce service avec le seul
        // client HTTP, la mémoire des trackers est arrivée après eux.
        private readonly ?\AtlasTorrent\Repositories\TrackerProbeRepository $probes = null,
    ) {
    }

    /**
     * @param list<string> $announceUrls URLs d'annonce du torrent, telles que
     *                                   conservées à la publication.
     *
     * @return array{seeders: int, leechers: int, completed: int}|null
     *         Null si aucun tracker n'a répondu pour ce torrent.
     */
    public function scrape(string $infoHash, array $announceUrls): ?array
    {
        $totals = ['seeders' => 0, 'leechers' => 0, 'completed' => 0];
        $answered = false;

        foreach ($this->detail($infoHash, $announceUrls) as $tracker) {
            if (!$tracker['ok']) {
                continue;
            }

            $answered = true;

            // Le même membre peut annoncer sur plusieurs trackers publics :
            // additionner les compteurs compterait deux fois les mêmes pairs.
            // Le maximum par tracker évite la double comptabilisation.
            foreach ($totals as $key => $value) {
                $totals[$key] = max($value, $tracker[$key]);
            }
        }

        return $answered ? $totals : null;
    }

    /**
     * Relevé tracker par tracker, pour le diagnostic.
     *
     * `scrape()` n'en garde que l'agrégat, ce qui suffit à afficher un
     * compteur mais pas à comprendre pourquoi il est faux : un tracker muet et
     * un tracker qui répond « zéro seedeur » donnent le même total, et ne se
     * corrigent pas de la même façon.
     *
     * L'URL n'est jamais rendue telle quelle. Beaucoup de trackers publics
     * authentifient leur scrape par une passkey placée dans la query : la
     * restituer à l'écran l'exposerait à qui peut lire la page.
     *
     * @param list<string> $announceUrls
     *
     * @return list<array{host: string, ok: bool, alive: bool, seeders: int, leechers: int, completed: int}>
     */
    public function detail(string $infoHash, array $announceUrls): array
    {
        $binary = hex2bin($infoHash);

        if ($binary === false) {
            return [];
        }

        // Les hôtes muets depuis plusieurs passages sont écartés : ils
        // consomment leur délai d'attente entier pour ne rien apprendre, et ce
        // sont eux qui font l'essentiel du coût du relevé.
        $ecartes = $this->probes?->silencedHosts() ?? [];

        // Toutes les URL à essayer, à plat, pour être menées de front. Une
        // requête après l'autre, chaque tracker mort ajoutait son délai à
        // celui du précédent.
        $requetes = [];
        $parTracker = [];

        foreach ($announceUrls as $index => $announce) {
            $hote = $this->hostOf($announce);
            $parTracker[$index] = [
                'host' => $hote, 'ok' => false, 'alive' => false,
                'seeders' => 0, 'leechers' => 0, 'completed' => 0,
            ];

            if (isset($ecartes[$hote])) {
                continue;
            }

            foreach ($this->scrapeUrlsFor($announce) as $rang => $scrapeUrl) {
                // L'URL conserve la query d'origine (passkey…) : le séparateur
                // de l'info_hash s'adapte, faute de quoi la requête entière est
                // engloutie dans le dernier paramètre et le tracker la refuse.
                $separator = str_contains($scrapeUrl, '?') ? '&' : '?';
                $requetes[$index . ':' . $rang] = $scrapeUrl . $separator
                    . http_build_query(['info_hash' => $binary]);
            }
        }

        $reponses = $requetes === []
            ? []
            : $this->http->getMany($requetes, ['User-Agent' => 'Veldra/1.0']);

        foreach ($reponses as $clef => $result) {
            [$index] = explode(':', (string) $clef, 2);
            $index = (int) $index;

            if ($parTracker[$index]['ok']) {
                continue; // une variante d'URL a déjà donné les compteurs
            }

            if (!$result['ok'] || $result['body'] === '') {
                continue;
            }

            $counts = $this->parseScrapeResponse($result['body'], $binary);

            if ($counts === null) {
                continue;
            }

            $connu = (bool) $counts['known'];
            unset($counts['known']);

            $parTracker[$index] = [
                'host' => $parTracker[$index]['host'],
                'ok' => $connu,
                // Le tracker a parlé : il est joignable, qu'il suive ce hash ou non.
                'alive' => true,
            ] + $counts;
        }

        foreach ($parTracker as $index => $releve) {
            // Un hôte écarté n'est ni un succès ni un échec : le compter
            // ferait grandir sa peine sans qu'on l'ait interrogé.
            if (!isset($ecartes[$releve['host']])) {
                // `alive` et non `ok` : sanctionner un tracker parce qu'il
                // ignore un hash le mettait en silence au bout de cinq
                // torrents inconnus, et il cessait alors d'être interrogé pour
                // ceux qu'il suit réellement.
                $this->probes?->record($releve['host'], $releve['alive']);
            }
        }

        return array_values($parTracker);
    }

    /**
     * Hôte d'une URL d'annonce, sans query — donc sans passkey.
     */
    private function hostOf(string $announceUrl): string
    {
        $parts = parse_url($announceUrl);

        if (!is_array($parts) || !isset($parts['host'])) {
            return 'tracker inconnu';
        }

        return (string) $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Dérive les URLs de scrape possibles d'une URL d'annonce.
     *
     * Deux familles : le chemin d'annonce se termine le plus souvent par
     * « announce » (parfois avec une extension .php) et son pendant scrape
     * remplace « announce » par « scrape » ; sinon on tente les variantes
     * courantes (scrape / scrape.php au même endroit). La requête de l'URL
     * d'origine est conservée : beaucoup de trackers authentifient leur scrape
     * par la même passkey que l'annonce.
     *
     * @return list<string>
     */
    private function scrapeUrlsFor(string $announceUrl): array
    {
        $parts = parse_url($announceUrl);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return [];
        }

        $scheme = strtolower((string) $parts['scheme']);

        if (!in_array($scheme, ['http', 'https'], true)) {
            return [];
        }

        $base = $scheme . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . '/';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $path = (string) ($parts['path'] ?? '/');
        $segments = explode('/', trim($path, '/'));

        if ($segments === [] || $segments[0] === '') {
            return [];
        }

        $last = array_pop($segments);
        $repertoire = $segments === [] ? $base : $base . implode('/', $segments) . '/';
        $scrapes = [];

        if (str_starts_with(strtolower($last), 'announce')) {
            $suffix = str_ends_with(strtolower($last), '.php') ? '.php' : '';
            $scrapes[] = $repertoire . 'scrape' . $suffix . $query;
        } else {
            // Pas de convention announce→scrape : on tente les noms courants
            // au même emplacement. Le premier qui répond fait foi.
            $scrapes[] = $repertoire . 'scrape' . $query;
            $scrapes[] = $repertoire . 'scrape.php' . $query;
        }

        return $scrapes;
    }

    /**
     * Lit les compteurs du hash dans une réponse de scrape bencodée.
     *
     * @return array{seeders: int, leechers: int, completed: int}|null
     */
    /**
     * @return array{known: bool, seeders: int, leechers: int, completed: int}|null
     *         Null si la réponse n'est pas un scrape exploitable.
     */
    private function parseScrapeResponse(string $body, string $binary): ?array
    {
        try {
            $decoded = BencodeDecoder::decode($body);
        } catch (\AtlasTorrent\Core\Bencode\BencodeException) {
            return null;
        }

        $files = is_array($decoded) ? ($decoded['files'] ?? null) : null;

        // Une réponse bencodée pourvue d'un dictionnaire `files` prouve que le
        // tracker est vivant, même si ce dictionnaire est vide. Distinguer les
        // deux est essentiel : un tracker en bonne santé qui ne suit pas *ce*
        // hash ne doit pas être compté en panne.
        if (!is_array($files)) {
            return null;
        }

        if (!isset($files[$binary]) || !is_array($files[$binary])) {
            return ['known' => false, 'seeders' => 0, 'leechers' => 0, 'completed' => 0];
        }

        $entry = $files[$binary];

        return [
            'known' => true,
            'seeders' => (int) ($entry['complete'] ?? 0),
            'leechers' => (int) ($entry['incomplete'] ?? 0),
            'completed' => (int) ($entry['downloaded'] ?? 0),
        ];
    }
}
