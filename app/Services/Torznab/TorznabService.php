<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torznab;

use AtlasTorrent\Services\PublicUrl;
use AtlasTorrent\Core\Cache\CacheInterface;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\TorznabSearchRepository;
use AtlasTorrent\Services\FreeleechService;
use DateTimeImmutable;

/**
 * API Torznab : le pont entre le catalogue et Radarr / Sonarr.
 *
 * Radarr et Sonarr interrogent un indexeur en envoyant un type de recherche
 * (`t=caps`, `search`, `movie`, `tvsearch`, `music`, `book`) et des critères.
 * Deux usages coexistent :
 *
 *   - la **synchronisation RSS**, sans aucun critère, toutes les quinze
 *     minutes, pour découvrir les nouveautés ;
 *   - la **recherche**, déclenchée par un besoin précis (un film, un épisode).
 *
 * Le premier est de loin le plus fréquent et renvoie toujours la même chose à
 * tout le monde : il est mis en cache, sans quoi chaque client interrogerait
 * la base en boucle pour un résultat identique.
 */
final class TorznabService
{
    private const MAX_LIMIT = 100;
    private const DEFAULT_LIMIT = 50;

    /** Durée de cache de la synchronisation RSS, en secondes. */
    private const RSS_CACHE_TTL = 60;

    public function __construct(
        private readonly TorznabSearchRepository $torrents,
        private readonly TorznabFeed $feed,
        private readonly FreeleechService $freeleech,
        private readonly SettingRepository $settings,
        private readonly CacheInterface $cache,
        private readonly Config $config,
        private readonly ?PublicUrl $publicUrlService = null,
    ) {
    }

    /**
     * Document de capacités (t=caps).
     */
    public function caps(): string
    {
        return $this->feed->caps(
            $this->siteName(),
            TorznabCategoryMap::capsCategories(),
            self::MAX_LIMIT,
            self::DEFAULT_LIMIT,
        );
    }

    /**
     * Exécute une recherche et rend le flux RSS Torznab.
     */
    public function search(TorznabQuery $query, string $apiKey): string
    {
        // La clé de cache porte sur les critères, jamais sur la clé d'API :
        // mélanger les clés servirait à l'un l'URL de téléchargement de
        // l'autre. Le filtre adulte en fait partie — il change le contenu du
        // flux, et l'omettre servirait à un membre qui a demandé à ne pas voir
        // ce contenu le flux non filtré d'un autre.
        if ($query->isRssSync()) {
            $key = 'torznab.rss.' . md5(serialize([
                $query->categorySlugs, $query->limit, $query->offset, $query->hideAdult,
            ]));

            /** @var array{items: array<int, array<string, mixed>>, total: int} $data */
            $data = $this->cache->remember(
                $key,
                self::RSS_CACHE_TTL,
                fn (): array => $this->fetch($query),
            );
        } else {
            $data = $this->fetch($query);
        }

        return $this->feed->rss($data['items'], [
            'site' => $this->siteName(),
            'base' => $this->baseUrl(),
            'apiKey' => $apiKey,
            'offset' => $query->offset,
            'total' => $data['total'],
            'minimumRatio' => $this->minimumRatio(),
            'minimumSeedTime' => $this->minimumSeedTime(),
            'factors' => fn (array $torrent): array => $this->volumeFactors($torrent),
        ]);
    }

    /**
     * Résultats et total, sans mise en forme.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    private function fetch(TorznabQuery $query): array
    {
        return [
            'items' => $this->torrents->search($query),
            'total' => $this->torrents->total($query),
        ];
    }

    /**
     * Facteurs de volume d'une release.
     *
     * `downloadvolumefactor` à 0 signale une release gratuite : Radarr et
     * Sonarr peuvent alors la préférer, voire n'accepter qu'elle. Le freeleech
     * peut venir du torrent lui-même, d'une échéance posée dessus, ou d'un
     * freeleech global en cours — les trois se valent côté client.
     *
     * `uploadvolumefactor` reste à 1 : le site ne pratique pas d'upload
     * multiplié.
     *
     * @param array<string, mixed> $torrent
     * @return array{download: string, upload: string}
     */
    private function volumeFactors(array $torrent): array
    {
        $now = new DateTimeImmutable();
        $gratuit = $this->freeleech->isFreeleech($torrent, $now);

        if (!$gratuit && !empty($torrent['freeleech_until'])) {
            $until = strtotime((string) $torrent['freeleech_until']);
            $gratuit = $until !== false && $until > $now->getTimestamp();
        }

        return [
            'download' => $gratuit ? '0' : '1',
            'upload' => '1',
        ];
    }

    /**
     * Ratio minimum exigé du membre, tel que le comprend Torznab.
     */
    private function minimumRatio(): string
    {
        $value = $this->settings->value('user.min_ratio_download');

        return $value !== null && $value !== '' ? $value : '0';
    }

    /**
     * Temps de seed exigé après un téléchargement, en secondes.
     *
     * Radarr et Sonarr s'en servent pour ne pas retirer un torrent avant que
     * l'obligation soit remplie : c'est ce qui évite les hit & run par
     * inadvertance.
     */
    private function minimumSeedTime(): int
    {
        return (int) $this->config->get('site.hr.seedtime_seconds', 259200);
    }

    private function siteName(): string
    {
        return (string) $this->config->get('app.name', 'Veldra');
    }

    private function baseUrl(): string
    {
        return $this->publicUrl();
    }

    /**
     * Borne la taille de page demandée par le client.
     */
    public static function clampLimit(int $limit): int
    {
        return $limit > 0 ? min($limit, self::MAX_LIMIT) : self::DEFAULT_LIMIT;
    }

    /**
     * Adresse publique du site : jamais une IP (voir PublicUrl).
     */
    private function publicUrl(): string
    {
        return ($this->publicUrlService ?? new PublicUrl($this->config))->base();
    }
}
