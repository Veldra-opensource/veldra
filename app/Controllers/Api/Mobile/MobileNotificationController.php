<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Services\Forum\ForumBrowser;
use AtlasTorrent\Services\Messages\MessageInboxService;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\Mobile\MobilePresenter;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\ReportService;

/**
 * Notifications, côté application mobile.
 *
 * Le téléphone interroge `/nouvelles` en arrière-plan et affiche lui-même
 * les alertes : aucun service tiers ne reçoit le contenu des notifications,
 * et le serveur ne garde aucune trace de ces passages (politique Zero Log).
 */
final class MobileNotificationController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobilePresenter $present,
        private readonly NotificationService $notifications,
        private readonly MessageInboxService $inbox,
        private readonly ForumBrowser $forum,
        private readonly TorrentPublishRepository $publications,
        private readonly ReportService $reports,
    ) {
    }

    public function index(Request $request): Response
    {
        $userId = $this->guard->userId();
        $liste = $this->notifications->paginated($userId, max(1, (int) $request->query('page', 1)), 25);

        return new JsonResponse([
            'unread' => $this->notifications->unreadCount($userId),
            'items' => array_map($this->item(...), $liste['items']),
            'page' => (int) $liste['page'],
            'pages' => (int) $liste['pages'],
            'total' => (int) $liste['total'],
        ]);
    }

    public function markRead(Request $request): Response
    {
        return new JsonResponse(['ok' => $this->notifications->markRead((int) $request->route('id'), $this->guard->userId())]);
    }

    public function markAllRead(): Response
    {
        $this->notifications->markAllRead($this->guard->userId());

        return new JsonResponse(['ok' => true]);
    }

    /**
     * Ce qui est nouveau depuis le dernier passage du téléphone.
     *
     * `depuis` (date du serveur renvoyée au passage précédent) et
     * `forum_apres` (dernier message vu) sont fournis par l'application ;
     * au premier passage, seuls les repères sont renvoyés, pour ne pas
     * déclencher une avalanche d'alertes anciennes.
     */
    public function news(Request $request): Response
    {
        $userId = $this->guard->userId();
        // Relevée avant les lectures : rien de créé pendant la requête n'est perdu.
        $maintenant = $this->notifications->clock();
        $depuis = (string) $request->string('depuis');
        $premier = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $depuis) !== 1;
        $forumApres = max(0, (int) $request->query('forum_apres', 0));
        $toutLeForum = $request->string('forum_tout') === '1' && $this->guard->can('forum.view');

        $conversations = [];
        if ($this->guard->can('message.send')) {
            $boite = $this->inbox->inbox($userId, 1, 1);
            foreach ([...$boite['direct']['items'], ...$boite['group']['items']] as $c) {
                if ((int) ($c['unread_count'] ?? 0) > 0) {
                    $conversations[] = $this->present->conversation($c);
                }
            }
        }

        $staff = null;
        if ($this->guard->can('torrent.validate') || $this->guard->can('moderation.view_reports')) {
            $staff = [
                'pending_torrents' => $this->guard->can('torrent.validate') ? $this->publications->countPending() : 0,
                'open_reports' => $this->guard->can('moderation.view_reports') ? $this->reports->openCount() : 0,
            ];
        }

        $forum = [];
        if ($toutLeForum && $forumApres > 0) {
            $forum = array_map(static fn (array $p): array => [
                'id' => (int) $p['id'],
                'topic_id' => (int) $p['topic_id'],
                'topic_title' => (string) $p['topic_title'],
                'forum' => (string) $p['forum_name'],
                'author' => (string) $p['author_name'],
                'new_topic' => (bool) $p['is_first'],
                'created_at' => (string) $p['created_at'],
            ], $this->forum->latestPostsAfter($forumApres, $userId));
        }

        return new JsonResponse([
            'server_time' => $maintenant,
            'notifications' => $premier ? [] : array_map($this->item(...), $this->notifications->unreadSince($userId, $depuis)),
            'unread_notifications' => $this->notifications->unreadCount($userId),
            'conversations' => $conversations,
            'staff' => $staff,
            'forum' => $forum,
            'latest_post_id' => $toutLeForum ? $this->forum->latestPostId() : $forumApres,
        ]);
    }

    /**
     * @param array<string, mixed> $n
     * @return array<string, mixed>
     */
    private function item(array $n): array
    {
        return [
            'id' => (int) $n['id'],
            'type' => (string) $n['type'],
            'title' => (string) $n['title'],
            'url' => (string) ($n['url'] ?? ''),
            'actor' => $n['actor_name'] ?? null,
            'count' => (int) ($n['occurrences'] ?? 1),
            'read' => (bool) ($n['is_read'] ?? false),
            'created_at' => (string) $n['created_at'],
        ];
    }
}
