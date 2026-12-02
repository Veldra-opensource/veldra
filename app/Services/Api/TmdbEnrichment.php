<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Api;

use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Repositories\TorrentAttributeRepository;
use AtlasTorrent\Repositories\TorrentCategoryRepository;
use AtlasTorrent\Services\Torrent\Suggestion\ReleaseNameParser;
use AtlasTorrent\Services\Torrent\Suggestion\SuggestionImageFetcher;
use AtlasTorrent\Services\Torrent\TmdbLookupService;
use AtlasTorrent\Services\Torrent\TorrentFileReader;
use AtlasTorrent\Services\Torrent\TorrentScreenshotService;
use Throwable;

/**
 * Complète une publication API avec la fiche TMDB, à la demande du client.
 *
 * C'est l'équivalent serveur du bouton « Utiliser cette correspondance » du
 * formulaire web : description, identifiants externes, genres et affiches.
 * Rien de ce que le client a fourni n'est remplacé ; seuls les champs vides
 * sont complétés.
 *
 * Une fiche introuvable n'est pas une erreur : la publication suit son cours
 * avec ce que le client a envoyé, et la réponse dit pourquoi rien n'a été
 * ajouté.
 */
final class TmdbEnrichment
{
    public function __construct(
        private readonly TmdbLookupService $tmdb,
        private readonly TorrentFileReader $reader,
        private readonly TorrentCategoryRepository $categories,
        private readonly TorrentAttributeRepository $attributes,
        private readonly ReleaseNameParser $parser,
        private readonly SuggestionImageFetcher $images,
        private readonly TorrentScreenshotService $screenshots,
    ) {
    }

    public function requested(Request $request): bool
    {
        return $request->string('tmdb_lookup') === '1';
    }

    /**
     * Interroge TMDB et prépare les champs à compléter.
     *
     * @return array{overrides: array<string, mixed>, images: array<int, string>, report: array<string, mixed>}
     */
    public function prepare(Request $request, int $userId): array
    {
        $input = $request->all();
        $torrent = $this->torrent($request);
        $release = trim((string) ($input['title'] ?? '')) ?: ($torrent['name'] ?? '');
        $categoryId = (int) ($input['category_id'] ?? 0);
        $category = $categoryId > 0 ? $this->categories->findActiveById($categoryId) : null;
        $tmdbId = is_numeric($input['tmdb_id'] ?? null) && (int) $input['tmdb_id'] > 0 ? (int) $input['tmdb_id'] : null;

        $kind = in_array($input['tmdb_type'] ?? null, ['movie', 'tv'], true)
            ? (string) $input['tmdb_type']
            : $this->parser->detectKind(
                $release,
                $category !== null ? (string) $category['slug'] : null,
                $torrent !== null ? $this->parser->detectKindFromFiles($torrent['files'], $torrent['name']) : null,
            );

        // Un identifiant sans type désigne un film : c'est le cas courant, et
        // essayer aussi les séries rattacherait une fiche sans rapport.
        if ($tmdbId !== null && $kind === null) {
            $kind = 'movie';
        }

        if ($release === '' && $tmdbId === null) {
            return $this->none(['status' => TmdbLookupService::NOT_FOUND]);
        }

        $fiche = $this->tmdb->lookup($userId, $release, $kind, $tmdbId);

        if ($fiche['status'] !== TmdbLookupService::APPLIED) {
            return $this->none(['status' => $fiche['status']]);
        }

        $overrides = [];

        if (trim((string) ($input['description'] ?? '')) === '') {
            $overrides['description'] = $this->tmdb->description($fiche);
        }

        foreach (['tmdb_id' => $fiche['id'], 'imdb_id' => $fiche['imdb_id'], 'tvdb_id' => $fiche['tvdb_id']] as $champ => $valeur) {
            if (trim((string) ($input[$champ] ?? '')) === '' && $valeur !== null) {
                $overrides[$champ] = (string) $valeur;
            }
        }

        $genres = $category !== null ? $this->genreValues((int) $category['id'], $fiche['genres'], $input['attributes'] ?? []) : [];

        if ($genres !== []) {
            $attributs = is_array($input['attributes'] ?? null) ? $input['attributes'] : [];
            $attributs['genre'] = $genres;
            $overrides['attributes'] = $attributs;
        }

        return [
            'overrides' => $overrides,
            'images' => array_values(array_filter([$fiche['poster'], $fiche['backdrop']])),
            'report' => [
                'status' => TmdbLookupService::APPLIED,
                'id' => $fiche['id'],
                'type' => $fiche['type'],
                'title' => $fiche['title'],
                'year' => $fiche['year'],
                'imdb_id' => $fiche['imdb_id'],
                'filled' => array_values(array_diff(array_keys($overrides), ['attributes'])),
                'genres' => count($genres),
                'images' => 0,
            ],
        ];
    }

    /**
     * Ajoute les affiches à la publication créée.
     *
     * @param array<int, string> $urls
     * @return int Nombre d'images ajoutées.
     */
    public function attachImages(int $torrentId, array $urls): int
    {
        $octets = [];

        foreach ($urls as $url) {
            $image = $this->images->download($url);

            if ($image !== null) {
                $octets[] = $image['bytes'];
            }
        }

        return $octets === [] ? 0 : $this->screenshots->appendImages($torrentId, $octets);
    }

    /**
     * Options du groupe « genre » de la catégorie qui correspondent aux genres
     * TMDB, sauf si le client a déjà choisi un genre.
     *
     * @param array<int, string> $genres Libellés du classement du site.
     * @return array<int, int>
     */
    private function genreValues(int $categoryId, array $genres, mixed $submitted): array
    {
        $groupe = null;

        foreach ($this->attributes->groupsForCategory($categoryId) as $candidat) {
            if ($candidat['slug'] === 'genre') {
                $groupe = $candidat;
                break;
            }
        }

        if ($groupe === null || $genres === []) {
            return [];
        }

        $proposes = [];
        array_walk_recursive($submitted, static function (mixed $valeur) use (&$proposes): void {
            $proposes[] = (int) $valeur;
        });

        $options = array_column($groupe['values'], 'id');

        if (array_intersect($options, $proposes) !== []) {
            return [];
        }

        $voulus = array_map(static fn (string $g): string => mb_strtolower($g), $genres);
        $retenus = array_values(array_map(
            static fn (array $v): int => (int) $v['id'],
            array_filter($groupe['values'], static fn (array $v): bool => in_array(mb_strtolower($v['name']), $voulus, true)),
        ));

        return $groupe['multiple'] ? $retenus : array_slice($retenus, 0, 1);
    }

    /**
     * Nom et fichiers du .torrent envoyé, ou null s'il est absent ou illisible :
     * la publication elle-même rapportera alors l'erreur.
     *
     * @return array{name: string, files: array<int, array{path: string, size: int}>}|null
     */
    private function torrent(Request $request): ?array
    {
        $file = $request->file('torrent');
        $chemin = (string) ($file['tmp_name'] ?? '');

        if ($chemin === '' || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($chemin)) {
            return null;
        }

        try {
            $meta = $this->reader->read((string) file_get_contents($chemin));
        } catch (Throwable) {
            return null;
        }

        return ['name' => (string) $meta['name'], 'files' => $meta['files']];
    }

    /**
     * @param array<string, mixed> $report
     * @return array{overrides: array<string, mixed>, images: array<int, string>, report: array<string, mixed>}
     */
    private function none(array $report): array
    {
        return ['overrides' => [], 'images' => [], 'report' => $report];
    }
}
