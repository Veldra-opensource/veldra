<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api;

use AtlasTorrent\Services\DownloadGuard;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Repositories\TorrentAttributeRepository;
use AtlasTorrent\Repositories\TorrentCategoryRepository;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Torrent\UploadEligibilityService;
use AtlasTorrent\Services\Torrent\AnnounceUrlBuilder;
use AtlasTorrent\Services\Torrent\TorrentActionService;
use AtlasTorrent\Services\Torrent\TorrentBrowser;
use AtlasTorrent\Repositories\UserCredentialRepository;
use AtlasTorrent\Support\TorrentRequestFilters;

/**
 * API publique v1, authentifiée par jeton personnel.
 *
 * Le groupe de routes existait, vide, avec un commentaire renvoyant à plus
 * tard. Il bloquait le client Veldra, pour lequel une catégorie du
 * catalogue avait pourtant déjà été créée.
 *
 * Ce que l'API expose se limite à ce dont un client a besoin : qui suis-je,
 * que contient le catalogue, et donne-moi ce fichier. Rien sur les autres
 * membres — un jeton parle au nom d'une personne, pas au nom du site.
 *
 * Aucun contrôleur ne relit l'en-tête : le middleware a déjà authentifié, et
 * dépose le compte dans ApiContext.
 */
final class V1Controller
{
    public function __construct(
        private readonly ApiContext $context,
        private readonly UserRepository $users,
        private readonly UserCredentialRepository $credentials,
        private readonly TorrentBrowser $browser,
        private readonly TorrentActionService $actions,
        private readonly DownloadGuard $downloadGuard,
        private readonly AnnounceUrlBuilder $announce,
        private readonly TorrentCategoryRepository $categories,
        private readonly TorrentAttributeRepository $attributes,
        private readonly PermissionService $permissions,
        private readonly UploadEligibilityService $eligibility,
    ) {
    }

    /**
     * Le compte qui présente le jeton.
     */
    public function me(): Response
    {
        $userId = $this->context->requireUserId();
        $user = $this->users->findById($userId) ?? throw new NotFoundException('Compte introuvable.');

        $passkey = $this->credentials->passkey($userId);
        $publication = $this->eligibility->check($userId);

        return $this->json([
            'username' => $user->username,
            'level' => $user->level,
            // Grade et droit de publier : un outil d'envoi prévient avant de
            // lancer un lot qu'un « Nouveau membre » ne peut pas encore publier.
            'role' => $publication['role'],
            'upload' => [
                'allowed' => $publication['allowed'],
                'reason' => $publication['reason'],
                'message' => $publication['message'],
                'available_at' => $publication['available_at'],
                'wait_seconds' => $publication['wait_seconds'],
            ],
            'token_scopes' => $this->context->scopes(),
            // Ce jeton-ci peut-il publier ? Le staff n'a pas besoin de la portée.
            'token_can_upload' => $publication['role']['staff']
                || $this->context->hasScope(\AtlasTorrent\Services\ApiTokenService::SCOPE_UPLOAD),
            'ratio' => $user->ratio(),
            'uploaded' => $user->effectiveUpload(),
            'downloaded' => $user->downloaded,
            'seedtime_seconds' => $user->seedtimeSeconds,
            'bonus_points' => $user->bonusPoints,
            'can_download' => $user->canDownload(),
            'freeleech_until' => $this->users->freeleechUntil($userId),
            // Les adresses d'annonce portent la clé : elles ne sortent que
            // vers le compte qui vient de la présenter.
            'announce_urls' => $passkey === null ? [] : $this->announce->forPasskey($passkey),
        ]);
    }

    /**
     * Dernières sorties et exclusivités, comme la page d'accueil.
     */
    public function latest(): Response
    {
        $userId = $this->context->requireUserId();
        $home = $this->browser->home($userId);

        return $this->json([
            'latest' => $this->serializeTorrents($home['latest'] ?? []),
            'exclusives' => $this->serializeTorrents($home['exclusives'] ?? []),
        ]);
    }

    /**
     * Catalogue, avec les mêmes filtres que la page web, filtres avancés
     * compris (taille, dates, seedeurs, uploader, tags).
     */
    public function torrents(Request $request): Response
    {
        $userId = $this->context->requireUserId();

        $filtres = TorrentRequestFilters::advancedFilters([
            'taille_min' => (string) $request->string('taille_min'),
            'taille_max' => (string) $request->string('taille_max'),
            'ajoute_apres' => (string) $request->string('ajoute_apres'),
            'ajoute_avant' => (string) $request->string('ajoute_avant'),
            'seedeurs_min' => (string) $request->string('seedeurs_min'),
            'uploader' => (string) $request->string('uploader'),
            'tags' => $request->query('tags'),
        ]);

        $listing = $this->browser->index(
            max(1, (int) $request->query('page', 1)),
            $userId,
            trim((string) $request->string('q')),
            $request->filled('categorie') ? (string) $request->string('categorie') : null,
            $request->string('freeleech') === '1',
            (string) $request->string('tri', 'recent'),
            $request->string('exclusif') === '1',
            [],
            $filtres,
        );

        return $this->json([
            'page' => $listing['page'] ?? 1,
            'pages' => $listing['pages'] ?? 1,
            'total' => $listing['total'] ?? 0,
            'items' => $this->serializeTorrents($listing['items'] ?? []),
        ]);
    }

    /**
     * Catégories du catalogue, dans l'ordre d'affichage.
     *
     * Chaque catégorie porte ce qu'il faut pour publier par l'API sans
     * deviner : son identifiant (`category_id` de `POST /api/v1/torrents`),
     * le droit du porteur d'y publier, et ses groupes d'attributs, obligatoires
     * ou non, avec l'identifiant de chaque option (`attributes[groupe][]`).
     *
     * Les catégories adultes sont marquées : le client décide de les montrer
     * ou non, comme le fait le site selon la préférence du membre.
     */
    public function categories(): Response
    {
        $userId = $this->context->requireUserId();
        $peutPublier = $this->permissions->has($userId, 'torrent.upload');
        $groupes = $this->attributes->groupsByCategory();

        // Une catégorie réservée emporte ses sous-catégories, comme dans le
        // menu du formulaire de publication.
        $aplatir = function (array $nodes, bool $parentOuvert) use (&$aplatir, $userId, $groupes): array {
            $plats = [];

            foreach ($nodes as $node) {
                $id = (int) $node['id'];
                $permission = (string) ($node['upload_permission'] ?? '');
                $ouverte = $parentOuvert
                    && ($permission === '' || $this->permissions->has($userId, $permission));

                $plats[] = [
                    'id' => $id,
                    'slug' => (string) $node['slug'],
                    'name' => (string) $node['name'],
                    'parent' => $node['parent_id'] !== null ? (int) $node['parent_id'] : null,
                    'is_adult' => (bool) ($node['is_adult'] ?? false),
                    'can_upload' => $ouverte,
                    'attributes' => array_map(
                        static fn (array $groupe): array => [
                            'id' => (int) $groupe['id'],
                            'slug' => (string) $groupe['slug'],
                            'name' => (string) $groupe['name'],
                            'required' => (bool) $groupe['required'],
                            'multiple' => (bool) $groupe['multiple'],
                            'field' => 'attributes[' . $groupe['slug'] . '][]',
                            'options' => array_map(
                                static fn (array $valeur): array => [
                                    'id' => (int) $valeur['id'],
                                    'slug' => (string) $valeur['slug'],
                                    'name' => (string) $valeur['name'],
                                ],
                                $groupe['values'],
                            ),
                        ],
                        $groupes[$id] ?? [],
                    ),
                ];

                if (($node['children'] ?? []) !== []) {
                    $plats = [...$plats, ...$aplatir($node['children'], $ouverte)];
                }
            }

            return $plats;
        };

        return $this->json(['items' => $aplatir($this->categories->listWithCounts(false), $peutPublier)]);
    }

    /**
     * Fiche d'un torrent.
     */
    public function torrent(Request $request): Response
    {
        $userId = $this->context->requireUserId();
        $detail = $this->browser->show((int) $request->route('id'), 1, $userId);
        $torrent = $detail['torrent'];

        return $this->json([
            'id' => (int) $torrent['id'],
            'title' => (string) $torrent['title'],
            'category' => $torrent['category_name'] ?? null,
            'size_bytes' => (int) ($torrent['size_bytes'] ?? 0),
            'file_count' => (int) ($torrent['file_count'] ?? 0),
            'info_hash' => (string) $torrent['info_hash'],
            'seeders' => (int) ($torrent['seeders'] ?? 0),
            'leechers' => (int) ($torrent['leechers'] ?? 0),
            'is_freeleech' => (bool) ($torrent['is_freeleech'] ?? false),
            'uploader' => ($torrent['uploader_retired_at'] ?? null) !== null
                ? null
                : ($torrent['uploader_name'] ?? null),
            'created_at' => (string) ($torrent['created_at'] ?? ''),
            'files' => array_map(
                static fn (array $f): array => [
                    'path' => (string) $f['path'],
                    'size_bytes' => (int) $f['size_bytes'],
                ],
                array_values($detail['files'] ?? []),
            ),
        ]);
    }

    /**
     * Le fichier `.torrent`, avec la clé du porteur du jeton.
     *
     * Même règle que sur le site : un compte restreint ne télécharge pas. La
     * vérification est refaite ici — un client ne doit pas pouvoir contourner
     * une restriction en passant par l'API.
     */
    public function download(Request $request): Response
    {
        $userId = $this->context->requireUserId();
        $user = $this->users->findById($userId) ?? throw new NotFoundException('Compte introuvable.');

        $this->downloadGuard->assertAllowed($user);

        $metainfo = $this->actions->metainfo((int) $request->route('id'), $userId);

        return new Response($metainfo['content'], 200, [
            'Content-Type' => 'application/x-bittorrent',
            'Content-Disposition' => 'attachment; filename="'
                . str_replace(['"', "\r", "\n"], '', $metainfo['filename']) . '"',
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function serializeTorrents(array $items): array
    {
        return array_map(
            fn (array $t): array => [
                'id' => (int) $t['id'],
                'title' => (string) $t['title'],
                'category' => $t['category_name'] ?? null,
                'size_bytes' => (int) ($t['size_bytes'] ?? 0),
                'seeders' => (int) ($t['seeders'] ?? 0),
                'leechers' => (int) ($t['leechers'] ?? 0),
                'is_freeleech' => (bool) ($t['is_freeleech'] ?? false),
                'is_exclusive' => (bool) ($t['is_exclusive'] ?? false),
                'created_at' => (string) ($t['created_at'] ?? ''),
            ],
            array_values($items),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status = 200): Response
    {
        return new Response(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }
}
