<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Controllers\Torrent\TorrentController;
use AtlasTorrent\Controllers\Torrent\TorrentScreenshotController;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Repositories\TorrentCategoryRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\DownloadGuard;
use AtlasTorrent\Services\FreeleechService;
use AtlasTorrent\Services\Messages\MessageInboxService;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\Mobile\MobilePresenter;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\Torrent\TorrentActionService;
use AtlasTorrent\Services\Torrent\TorrentBrowser;
use AtlasTorrent\Support\TorrentRequestFilters;

/**
 * Accueil, catalogue, fiches et favoris, côté application mobile.
 *
 * Les données viennent des mêmes services que les pages du site, avec les
 * mêmes permissions (`torrent.view`, `torrent.comment`, `torrent.download`).
 */
final class MobileCatalogController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobilePresenter $present,
        private readonly TorrentBrowser $browser,
        private readonly TorrentActionService $actions,
        private readonly MessageInboxService $inbox,
        private readonly DownloadGuard $downloadGuard,
        private readonly UserRepository $users,
        private readonly TorrentScreenshotController $screenshots,
        private readonly TorrentCategoryRepository $categories,
        private readonly FreeleechService $freeleech,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * Freeleech global en cours (bandeau du site), ou null.
     *
     * @return array{reason: string}|null
     */
    private function event(): ?array
    {
        return $this->freeleech->isActive() ? ['reason' => $this->freeleech->reason()] : null;
    }

    /**
     * Accueil : dernières sorties, exclusivités et messages non lus.
     */
    public function home(): Response
    {
        $userId = $this->guard->require('torrent.view');
        $home = $this->browser->home($userId);
        $boite = $this->guard->can('message.send') ? $this->inbox->inbox($userId, 1, 1) : null;

        return new JsonResponse([
            'latest' => $this->present->torrents($home['latest'] ?? []),
            'exclusives' => $this->present->torrents($home['exclusives'] ?? []),
            'freeleech_event' => $this->event(),
            'unread_messages' => $boite === null ? 0 : $this->inbox->unreadCount($userId),
            'conversations' => $boite === null ? [] : array_map(
                $this->present->conversation(...),
                array_slice([...$boite['direct']['items'], ...$boite['group']['items']], 0, 5),
            ),
        ]);
    }

    public function torrents(Request $request): Response
    {
        $userId = $this->guard->require('torrent.view');

        $listing = $this->browser->index(
            max(1, (int) $request->query('page', 1)),
            $userId,
            trim((string) $request->string('q')),
            $request->filled('categorie') ? (string) $request->string('categorie') : null,
            $request->string('freeleech') === '1',
            (string) $request->string('tri', 'recent'),
            $request->string('exclusif') === '1',
            [],
            TorrentRequestFilters::advancedFilters([
                'seedeurs_min' => (string) $request->string('seedeurs_min'),
            ]),
        );

        return new JsonResponse([
            'items' => $this->present->torrents($listing['items'] ?? []),
            'page' => (int) ($listing['page'] ?? 1),
            'pages' => (int) ($listing['pages'] ?? 1),
            'total' => (int) ($listing['total'] ?? 0),
            'freeleech_event' => $this->event(),
        ]);
    }

    public function torrent(Request $request): Response
    {
        $userId = $this->guard->require('torrent.view');
        $detail = $this->browser->show((int) $request->route('id'), max(1, (int) $request->query('page', 1)), $userId);
        $this->notifications->markSeen($userId, 'torrent', (int) $request->route('id'));

        return new JsonResponse([
            'torrent' => $this->present->torrentDetail($detail),
            'can_comment' => $this->guard->can('torrent.comment'),
            'can_download' => $this->guard->can('torrent.download'),
            'freeleech_event' => $this->event(),
        ]);
    }

    public function favorite(Request $request): Response
    {
        $userId = $this->guard->require('torrent.view');

        return new JsonResponse([
            'favorite' => $this->actions->toggleFavorite((int) $request->route('id'), $userId),
        ]);
    }

    public function favorites(Request $request): Response
    {
        $userId = $this->guard->require('torrent.view');
        $listing = $this->browser->favorites($userId, max(1, (int) $request->query('page', 1)));

        return new JsonResponse([
            'items' => $this->present->torrents($listing['items'] ?? []),
            'page' => (int) ($listing['page'] ?? 1),
            'pages' => (int) ($listing['pages'] ?? 1),
            'total' => (int) ($listing['total'] ?? 0),
        ]);
    }

    public function comment(Request $request): Response
    {
        $userId = $this->guard->require('torrent.comment');
        $data = Validator::make($request->all(), ['content' => TorrentController::RULES_COMMENT])->validate();

        return new JsonResponse([
            'id' => $this->actions->comment((int) $request->route('id'), $userId, (string) $data['content']),
        ]);
    }

    public function replyComment(Request $request): Response
    {
        $userId = $this->guard->require('torrent.comment');
        $data = Validator::make($request->all(), ['content' => TorrentController::RULES_COMMENT])->validate();

        return new JsonResponse([
            'id' => $this->actions->replyToComment(
                (int) $request->route('id'),
                (int) $request->route('commentId'),
                $userId,
                (string) $data['content'],
            ),
        ]);
    }

    public function voteComment(Request $request): Response
    {
        $userId = $this->guard->require('torrent.comment');
        $commentId = (int) $request->route('commentId');

        return new JsonResponse([
            'voted' => $this->actions->toggleCommentVote((int) $request->route('id'), $commentId, $userId),
            'votes' => $this->actions->commentVoteCount($commentId),
        ]);
    }

    public function nfo(Request $request): Response
    {
        $nfo = $this->browser->nfo((int) $request->route('id'), $this->guard->require('torrent.view'));

        return new JsonResponse(['nfo' => $nfo['nfo'], 'generated' => $nfo['nfo_source'] === 'generated']);
    }

    /**
     * Catégories, pour filtrer le catalogue comme sur le site.
     */
    public function categories(): Response
    {
        $this->guard->require('torrent.view');

        $aplatir = static function (array $nodes, int $profondeur) use (&$aplatir): array {
            $plats = [];

            foreach ($nodes as $node) {
                $plats[] = [
                    'slug' => (string) $node['slug'],
                    'name' => (string) $node['name'],
                    'depth' => $profondeur,
                    'count' => (int) ($node['torrent_count'] ?? 0),
                ];
                $plats = [...$plats, ...$aplatir($node['children'] ?? [], $profondeur + 1)];
            }

            return $plats;
        };

        return new JsonResponse(['items' => $aplatir($this->categories->listWithCounts(false), 0)]);
    }

    /**
     * Le `.torrent`, avec la clé du membre : même contrôle que sur le site.
     */
    public function download(Request $request): Response
    {
        $userId = $this->guard->require('torrent.download');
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
     * Captures et affiches : le site les sert derrière la session, l'application
     * les obtient avec son jeton.
     */
    public function screenshot(Request $request): Response
    {
        $this->guard->require('torrent.view');

        return $this->screenshots->show($request);
    }
}
