<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\ForumPostReactionRepository;
use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\ForumSubscriptionRepository;
use AtlasTorrent\Repositories\ForumTopicRepository;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\ReputationService;

/**
 * Réactions et abonnements.
 *
 * Ce que fait un lecteur d'un message sans l'écrire. La réputation qui en
 * découle est déléguée à ReputationService, qui en tient le registre.
 */
final class ForumEngagementService
{
    /** Réactions autorisées ; leur poids en réputation est décidé ailleurs. */
    private const REACTIONS = ['like', 'helpful', 'thanks'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ForumPostReactionRepository $reactions,
        private readonly ForumSubscriptionRepository $subscriptions,
        private readonly ForumTopicRepository $topics,
        private readonly ForumPostRepository $posts,
        private readonly PermissionService $permissions,
        private readonly ReputationService $reputation,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * Bascule une réaction sur un message.
     *
     * @param array<string, mixed> $post
     * @return bool true si la réaction est posée, false si elle est retirée.
     */
    public function toggleReaction(int $userId, array $post, string $reaction): bool
    {
        if (!in_array($reaction, self::REACTIONS, true)) {
            throw new ForbiddenException('Réaction inconnue.');
        }

        $postId = (int) $post['id'];
        $authorId = (int) $post['author_id'];

        // Se récompenser soi-même serait une fraude au score de réputation.
        if ($authorId === $userId) {
            throw new ForbiddenException('Vous ne pouvez pas réagir à votre propre message.');
        }

        return $this->connection->transaction(function () use ($userId, $postId, $authorId, $reaction): bool {
            if ($this->reactions->has($postId, $userId, $reaction)) {
                $this->reactions->remove($postId, $userId, $reaction);
                $this->reactions->adjustLikeCount($postId, -1);

                // La réputation est comptée une fois par membre et par message
                // (clé unique du registre) : retirer « Merci » ne doit pas
                // reprendre le point d'un « J'aime » toujours posé.
                if (!$this->reactions->hasAny($postId, $userId)) {
                    $this->reputation->revokeReaction($authorId, $userId, $postId);
                }

                return false;
            }

            $this->reactions->add($postId, $userId, $reaction);
            $this->reactions->adjustLikeCount($postId, 1);

            // La réaction est toujours posée ; seul le gain de réputation peut
            // être refusé si le plafond quotidien est atteint.
            $this->reputation->awardReaction($authorId, $userId, $postId, $reaction);

            return true;
        });
    }

    /**
     * Désigne ou retire la meilleure réponse d'un sujet.
     *
     * Réservé à l'auteur du sujet et aux modérateurs : lui seul sait ce qui l'a
     * débloqué, et laisser n'importe qui trancher ouvrirait la porte à
     * l'attribution complaisante des points de solution.
     *
     * @param array<string, mixed> $topic
     * @param array<string, mixed> $post
     * @return bool Nouvel état (true = désigné comme solution).
     */
    public function toggleSolution(int $userId, array $topic, array $post): bool
    {
        $topicId = (int) $topic['id'];
        $postId = (int) $post['id'];

        $isAuthor = (int) $topic['author_id'] === $userId;

        if (!$isAuthor && !$this->permissions->has($userId, 'forum.moderate')) {
            throw new ForbiddenException('Seul l’auteur du sujet peut désigner la meilleure réponse.');
        }

        if ((int) $post['topic_id'] !== $topicId) {
            throw new ForbiddenException('Ce message n’appartient pas à ce sujet.');
        }

        // Le premier message est la question : il ne peut pas être sa réponse.
        if ((int) $post['is_first'] === 1) {
            throw new ForbiddenException('Le message d’ouverture ne peut pas être la solution.');
        }

        $authorId = (int) $post['author_id'];
        $current = $topic['solution_post_id'] !== null ? (int) $topic['solution_post_id'] : null;

        return $this->connection->transaction(function () use ($topicId, $postId, $userId, $authorId, $current): bool {
            // Une distinction déjà posée ailleurs est d'abord retirée : un sujet
            // n'a qu'une seule solution.
            if ($current !== null && $current !== $postId) {
                $previous = $this->posts->findById($current);

                if ($previous !== null) {
                    $this->reputation->revokeSolution((int) $previous['author_id'], $userId, $current);
                }
            }

            if ($current === $postId) {
                $this->topics->setSolution($topicId, null);
                $this->reputation->revokeSolution($authorId, $userId, $postId);

                return false;
            }

            $this->topics->setSolution($topicId, $postId);
            $this->reputation->awardSolution($authorId, $userId, $postId);

            // La distinction rapporte de la réputation : celui qui la reçoit
            // doit l'apprendre autrement qu'en la découvrant par hasard.
            $this->notifications->notify(
                $authorId,
                'forum.solution',
                'Votre réponse a été retenue comme solution',
                '/forum/sujets/' . $topicId,
                $userId,
                'forum_topic',
                $topicId,
            );

            return true;
        });
    }

    /**
     * Bascule l'abonnement au sujet.
     *
     * @return bool Nouvel état (true = abonné).
     */
    public function toggleSubscription(int $userId, int $topicId): bool
    {
        if ($this->subscriptions->isSubscribed($topicId, $userId)) {
            $this->subscriptions->unsubscribe($topicId, $userId);

            return false;
        }

        $this->subscriptions->subscribe($topicId, $userId);

        return true;
    }
}
