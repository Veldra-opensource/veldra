<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api;

use AtlasTorrent\Services\DownloadGuard;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Repositories\UserCredentialRepository;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\Torrent\TorrentActionService;
use AtlasTorrent\Services\Torznab\TorznabCategoryMap;
use AtlasTorrent\Services\Torznab\TorznabQuery;
use AtlasTorrent\Services\Torznab\TorznabService;

/**
 * API Torznab : le point d'entrée qu'utilisent Radarr et Sonarr.
 *
 * Le protocole Torznab est un dialecte XML de Newznab. Radarr et Sonarr
 * appellent une seule URL avec un paramètre `t` qui décrit l'action :
 * `caps` (capacités), `search`, `movie`, `tvsearch`. Le téléchargement du
 * `.torrent` se fait via une URL distincte (`download`) qui porte la clé
 * du membre — le fichier est reconstruit avec sa passkey, comme pour le
 * flux RSS.
 *
 * L'authentification se fait par `apikey` dans l'URL (géré par le middleware
 * AuthenticateApiToken), jamais par session : Radarr et Sonarr ne savent pas
 * gérer de cookies.
 */
final class TorznabController
{
    public function __construct(
        private readonly ApiContext $context,
        private readonly TorznabService $torznab,
        private readonly TorrentActionService $actions,
        private readonly DownloadGuard $downloadGuard,
        private readonly UserRepository $users,
        private readonly UserCredentialRepository $credentials,
        private readonly PreferenceService $preferences,
        private readonly Config $config,
    ) {
    }

    /**
     * Point d'entrée unique : dispatch selon `t`.
     */
    public function index(Request $request): Response
    {
        $type = strtolower(trim((string) $request->query('t', '')));

        return match ($type) {
            'caps' => $this->capsResponse(),
            'search', 'movie', 'tvsearch', 'music', 'book' => $this->searchResponse($request),
            default => $this->capsResponse(),
        };
    }

    /**
     * Téléchargement du .torrent, avec la passkey du porteur du jeton.
     */
    public function download(Request $request): Response
    {
        $userId = $this->context->requireUserId();
        $user = $this->users->findById($userId) ?? throw new NotFoundException('Compte introuvable.');

        $this->downloadGuard->assertAllowed($user);

        $metainfo = $this->actions->metainfo((int) $request->query('id', 0), $userId);

        return new Response($metainfo['content'], 200, [
            'Content-Type' => 'application/x-bittorrent',
            'Content-Disposition' => 'attachment; filename="'
                . str_replace(['"', "\r", "\n"], '', $metainfo['filename']) . '"',
        ]);
    }

    private function capsResponse(): Response
    {
        return new Response(
            $this->torznab->caps(),
            200,
            ['Content-Type' => 'application/xml; charset=utf-8'],
        );
    }

    private function searchResponse(Request $request): Response
    {
        $userId = $this->context->requireUserId();

        $xml = $this->torznab->search(
            $this->query($request, $userId),
            trim((string) $request->query('apikey', '')),
        );

        return new Response(
            $xml,
            200,
            ['Content-Type' => 'application/rss+xml; charset=utf-8'],
        );
    }

    /**
     * Traduit les paramètres d'URL en critères de recherche.
     *
     * C'est ici que le vocabulaire Newznab (codes de catégorie numériques,
     * `ep` pour l'épisode) devient celui du site.
     */
    private function query(Request $request, int $userId): TorznabQuery
    {
        $categorySlugs = [];

        foreach (explode(',', (string) $request->query('cat', '')) as $code) {
            $code = trim($code);

            if (is_numeric($code)) {
                $categorySlugs = [
                    ...$categorySlugs,
                    ...TorznabCategoryMap::slugsForCode((int) $code),
                ];
            }
        }

        return new TorznabQuery(
            search: trim((string) $request->query('q', '')),
            tmdbId: $this->nullableInt($request->query('tmdbid')),
            imdbId: $this->normalizeImdb((string) $request->query('imdbid', '')),
            tvdbId: $this->nullableInt($request->query('tvdbid')),
            season: $this->nullableIndex($request->query('season')),
            episode: $this->nullableIndex($request->query('ep')),
            categorySlugs: array_values(array_unique($categorySlugs)),
            limit: TorznabService::clampLimit((int) $request->query('limit', 0)),
            offset: max(0, (int) $request->query('offset', 0)),
            hideAdult: $this->preferences->enabled($userId, 'display.hide_adult'),
        );
    }

    /**
     * Numéro de saison ou d'épisode, zéro compris.
     *
     * Contrairement à un identifiant externe, zéro est ici une valeur légitime :
     * la saison 0 désigne les épisodes spéciaux chez TVDB.
     */
    private function nullableIndex(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int >= 0 ? $int : null;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    /**
     * Normalise un ID IMDB : ajoute le préfixe « tt » si absent.
     */
    private function normalizeImdb(string $imdb): ?string
    {
        $imdb = trim($imdb);

        if ($imdb === '') {
            return null;
        }

        if (!str_starts_with($imdb, 'tt')) {
            $imdb = 'tt' . ltrim($imdb, 't');
        }

        return $imdb;
    }
}