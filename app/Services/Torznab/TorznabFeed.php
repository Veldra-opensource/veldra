<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torznab;

/**
 * Sérialisation XML du protocole Torznab.
 *
 * Séparée de la recherche : décider quels torrents répondent à une requête et
 * les mettre en forme sont deux responsabilités. Cette classe ne connaît ni la
 * base ni les réglages — on lui donne des lignes et des paramètres de flux,
 * elle rend du XML.
 *
 * Le format est un RSS 2.0 étendu par l'espace de noms `torznab`, où chaque
 * métadonnée est portée par un `<torznab:attr name="…" value="…"/>`.
 */
final class TorznabFeed
{
    /**
     * Flux RSS complet.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $context Clés : site, base, apiKey, offset,
     *                                      total, factors (callable).
     */
    public function rss(array $items, array $context): string
    {
        $site = (string) $context['site'];
        $base = (string) $context['base'];

        $body = '';

        foreach ($items as $item) {
            $body .= $this->item($item, $context);
        }

        // `offset` et `total` sont ce qui permet à Radarr et Sonarr de savoir
        // qu'une page suivante existe. Sans eux, ils s'arrêtent au premier lot.
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<rss version="2.0"'
            . ' xmlns:atom="http://www.w3.org/2005/Atom"'
            . ' xmlns:torznab="http://torznab.com/schemas/2015/feed">'
            . '<channel>'
            . '<atom:link href="' . $this->x($base . '/api/v1/torznab') . '" rel="self" type="application/rss+xml"/>'
            . '<title>' . $this->x($site) . '</title>'
            . '<link>' . $this->x($base) . '</link>'
            . '<description>' . $this->x($site) . ' Torznab API</description>'
            . '<language>fr</language>'
            . '<torznab:response offset="' . (int) $context['offset']
            . '" total="' . (int) $context['total'] . '"/>'
            . $body
            . '</channel>'
            . '</rss>';
    }

    /**
     * Document de capacités (t=caps).
     *
     * @param list<array{id: int, name: string, subcats?: list<array{id: int, name: string}>}> $categories
     */
    public function caps(string $site, array $categories, int $maxLimit, int $defaultLimit): string
    {
        $xml = '';

        foreach ($categories as $cat) {
            $subs = '';

            foreach ($cat['subcats'] ?? [] as $sub) {
                $subs .= '<subcat id="' . $sub['id'] . '" name="' . $this->x($sub['name']) . '"/>';
            }

            $xml .= '<category id="' . $cat['id'] . '" name="' . $this->x($cat['name']) . '">'
                . $subs
                . '</category>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<caps>'
            . '<server title="' . $this->x($site) . '" version="1.0"/>'
            . '<limits max="' . $maxLimit . '" default="' . $defaultLimit . '"/>'
            . '<registration available="no" open="no"/>'
            . '<searching>'
            . '<search available="yes" supportedParams="q,cat,limit,offset"/>'
            . '<tv-search available="yes" supportedParams="q,cat,season,ep,tvdbid,imdbid,tmdbid,limit,offset"/>'
            . '<movie-search available="yes" supportedParams="q,cat,imdbid,tmdbid,limit,offset"/>'
            . '<music-search available="yes" supportedParams="q,cat,limit,offset"/>'
            . '<book-search available="yes" supportedParams="q,cat,limit,offset"/>'
            . '</searching>'
            . '<categories>' . $xml . '</categories>'
            . '</caps>';
    }

    /**
     * Un `<item>`, c'est-à-dire une release.
     *
     * @param array<string, mixed> $t
     * @param array<string, mixed> $context
     */
    private function item(array $t, array $context): string
    {
        $base = (string) $context['base'];
        $apiKey = (string) $context['apiKey'];

        $id = (int) $t['id'];
        $size = (int) ($t['size_bytes'] ?? 0);
        $seeders = (int) ($t['seeders'] ?? 0);
        $leechers = (int) ($t['leechers'] ?? 0);
        $category = TorznabCategoryMap::codeForSlug((string) ($t['category_slug'] ?? ''));
        $pubDate = $this->rssDate((string) ($t['created_at'] ?? ''));

        $downloadUrl = $base . '/api/v1/torznab/download?id=' . $id . '&apikey=' . urlencode($apiKey);
        $pageUrl = $base . '/torrents/' . $id;

        /** @var callable(array<string, mixed>): array{download: string, upload: string} $factors */
        $factors = $context['factors'];
        $volume = $factors($t);

        $attrs = '';

        if ($category > 0) {
            $attrs .= $this->attr('category', (string) $category);
        }

        foreach (['tmdbid' => 'tmdb_id', 'imdbid' => 'imdb_id', 'tvdbid' => 'tvdb_id'] as $name => $column) {
            if (!empty($t[$column])) {
                $attrs .= $this->attr($name, (string) $t[$column]);
            }
        }

        $attrs .= $this->attr('seeders', (string) $seeders);
        $attrs .= $this->attr('leechers', (string) $leechers);
        $attrs .= $this->attr('peers', (string) ($seeders + $leechers));
        $attrs .= $this->attr('grabs', (string) (int) ($t['times_completed'] ?? 0));
        $attrs .= $this->attr('files', (string) (int) ($t['file_count'] ?? 0));
        $attrs .= $this->attr('size', (string) $size);
        $attrs .= $this->attr('infohash', (string) $t['info_hash']);
        $attrs .= $this->attr('publishdate', $pubDate);

        // Le cœur de l'intégration à un tracker privé : sans ces quatre
        // attributs, Radarr et Sonarr ignorent qu'une release est gratuite et
        // ne savent pas combien de temps ils doivent la partager.
        $attrs .= $this->attr('downloadvolumefactor', $volume['download']);
        $attrs .= $this->attr('uploadvolumefactor', $volume['upload']);
        $attrs .= $this->attr('minimumratio', (string) $context['minimumRatio']);
        $attrs .= $this->attr('minimumseedtime', (string) $context['minimumSeedTime']);

        return '<item>'
            . '<title>' . $this->x((string) $t['title']) . '</title>'
            . '<guid isPermaLink="true">' . $this->x($pageUrl) . '</guid>'
            . '<comments>' . $this->x($pageUrl) . '</comments>'
            . '<link>' . $this->x($downloadUrl) . '</link>'
            . '<pubDate>' . $pubDate . '</pubDate>'
            . '<size>' . $size . '</size>'
            . ($category > 0 ? '<category>' . $category . '</category>' : '')
            . '<enclosure url="' . $this->x($downloadUrl) . '" length="' . $size
            . '" type="application/x-bittorrent"/>'
            . $attrs
            . '</item>';
    }

    private function attr(string $name, string $value): string
    {
        return '<torznab:attr name="' . $this->x($name) . '" value="' . $this->x($value) . '"/>';
    }

    /**
     * Date au format RSS (RFC 2822) depuis un DATETIME MySQL.
     */
    private function rssDate(string $datetime): string
    {
        $ts = strtotime($datetime);

        return $ts !== false ? date('r', $ts) : date('r');
    }

    /**
     * Échappe une valeur pour XML, caractères de contrôle retirés.
     */
    private function x(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
