<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\ForumTopicRepository;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Actions de modération sur les sujets : épingler, verrouiller, déplacer,
 * supprimer.
 *
 * L'autorisation est vérifiée en amont par le middleware de permission ; ce
 * service applique la décision et maintient les compteurs cohérents. Chaque
 * décision laisse une trace dans le journal de modération.
 */
final class ForumModerationService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ForumTopicRepository $topics,
        private readonly ForumPostRepository $posts,
        private readonly ForumCounters $counters,
        private readonly ForumPostService $postsService,
        private readonly ModerationLogService $log,
    ) {
    }

    public function setPinned(int $topicId, bool $pinned, int $staffId): void
    {
        $this->topics->setPinned($topicId, $pinned);

        $this->log->record(
            $staffId,
            $pinned ? 'forum.pinned' : 'forum.unpinned',
            'forum_topic',
            $topicId,
            $pinned ? 'Sujet épinglé' : 'Sujet désépinglé',
        );
    }

    public function setLocked(int $topicId, bool $locked, int $staffId): void
    {
        $this->topics->setLocked($topicId, $locked);

        $this->log->record(
            $staffId,
            $locked ? 'forum.locked' : 'forum.unlocked',
            'forum_topic',
            $topicId,
            $locked ? 'Sujet verrouillé' : 'Sujet déverrouillé',
        );
    }

    /**
     * Déplace un sujet vers un autre forum.
     *
     * Les compteurs des deux forums sont recalculés : celui d'origine perd le
     * sujet, celui d'arrivée le gagne, et son dernier message peut changer.
     *
     * @param array<string, mixed> $topic
     */
    public function move(array $topic, int $newForumId, int $staffId): void
    {
        $this->connection->transaction(function () use ($topic, $newForumId): void {
            $oldForumId = (int) $topic['forum_id'];

            $this->topics->move((int) $topic['id'], $newForumId);
            $this->counters->refresh($oldForumId);
            $this->counters->refresh($newForumId);
        });

        $this->log->record(
            $staffId,
            'forum.moved',
            'forum_topic',
            (int) $topic['id'],
            sprintf('« %s » déplacé vers un autre forum', (string) $topic['title']),
        );
    }

    /**
     * Supprime un sujet entier et tout ce qui s'y rattache.
     *
     * Le premier message est supprimé par le service de publication : c'est
     * lui qui connaît les notifications, pièces jointes, points de réputation
     * et signalements à nettoyer.
     *
     * @param array<string, mixed> $topic
     */
    public function deleteTopic(array $topic, int $staffId): void
    {
        $first = $this->posts->paginateByTopic((int) $topic['id'], 1, 0)[0] ?? null;

        if ($first === null) {
            return;
        }

        $this->postsService->deletePost($topic, $first, $staffId);
    }
}
