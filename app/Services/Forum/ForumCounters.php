<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Repositories\ForumForumRepository;
use AtlasTorrent\Repositories\ForumTopicRepository;

/**
 * Compteurs dénormalisés d'un forum.
 *
 * Nombre de sujets, de messages et dernier message sont stockés sur le forum
 * pour éviter de les recalculer à chaque affichage de l'accueil. Ils doivent
 * donc être rafraîchis après toute écriture — d'où cette classe partagée entre
 * la publication et la modération.
 */
final class ForumCounters
{
    public function __construct(
        private readonly ForumForumRepository $forums,
        private readonly ForumTopicRepository $topics,
    ) {
    }

    public function refresh(int $forumId): void
    {
        $counters = $this->forums->refreshCounters($forumId);

        if ($counters === null) {
            return;
        }

        $this->forums->updateCounters($forumId, [
            'topic_count' => (int) $counters['topic_count'],
            'post_count' => (int) $counters['post_count'],
            'last_topic_id' => $counters['last_topic_id'] !== null ? (int) $counters['last_topic_id'] : null,
            'last_topic_title' => $counters['last_topic_title'] !== null ? (string) $counters['last_topic_title'] : null,
            'last_post_at' => $counters['last_post_at'] !== null ? (string) $counters['last_post_at'] : null,
            'last_poster_id' => $counters['last_poster_id'] !== null ? (int) $counters['last_poster_id'] : null,
        ]);
    }

    /**
     * Reconstruit l'intégralité des compteurs depuis les données réelles :
     * d'abord les sujets (messages et dernier message), puis les forums
     * (nombre de sujets, de messages et dernier sujet actif).
     *
     * @return int Nombre de forums resynchronisés.
     */
    public function refreshAll(): int
    {
        $this->topics->rebuildCounters();

        $refreshed = 0;

        foreach ($this->forums->all() as $forum) {
            $this->refresh((int) $forum['id']);
            ++$refreshed;
        }

        return $refreshed;
    }
}
