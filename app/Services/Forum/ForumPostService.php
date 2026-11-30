<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\ForumTopicReadRepository;
use AtlasTorrent\Repositories\ForumTopicRepository;
use AtlasTorrent\Repositories\ModuleBanRepository;
use AtlasTorrent\Repositories\NotificationRepository;
use AtlasTorrent\Services\Forum\ForumAttachmentService;
use AtlasTorrent\Services\ReportService;
use AtlasTorrent\Services\RewardService;
use AtlasTorrent\Services\ReputationService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Publication sur le forum : sujets, réponses, corrections, suppressions.
 *
 * Toute écriture passe par une transaction : le message, ses pièces jointes,
 * les compteurs dénormalisés, la réputation et les notifications doivent rester
 * cohérents ensemble ou ne pas être écrits du tout.
 */
final class ForumPostService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ForumTopicRepository $topics,
        private readonly ForumPostRepository $posts,
        private readonly ForumTopicReadRepository $reads,
        private readonly NotificationRepository $notifications,
        private readonly ForumAttachmentService $attachments,
        private readonly ForumRenderer $renderer,
        private readonly ForumNotifier $notifier,
        private readonly ForumCounters $counters,
        private readonly ReputationService $reputation,
        private readonly ReportService $reports,
        private readonly RewardService $rewards,
        private readonly ModuleBanRepository $bans,
        private readonly ModerationLogService $log,
    ) {
    }

    /**
     * Un membre interdit de forum ne peut ni ouvrir de sujet ni répondre.
     */
    private function assertCanPost(int $userId): void
    {
        if ($this->bans->banned($userId, ModuleBanRepository::MODULE_FORUM)) {
            throw new ForbiddenException('Votre accès au forum est suspendu.');
        }
    }

    /**
     * Crée un sujet et son premier message.
     *
     * @return int Identifiant du sujet créé.
     */
    public function createTopic(int $userId, int $forumId, string $title, string $content): int
    {
        $this->assertCanPost($userId);

        $title = trim($title);
        $content = trim($content);

        return $this->connection->transaction(function () use ($userId, $forumId, $title, $content): int {
            $topicId = $this->topics->create($forumId, $userId, $title, $userId);

            $postId = $this->posts->create(
                $topicId,
                $userId,
                $content,
                $this->renderer->render($content),
                isFirst: true,
            );

            $this->attachments->linkToPost($postId, $userId, $content);
            $this->counters->refresh($forumId);

            // Écrire, c'est avoir lu : sans cela son propre sujet apparaîtrait
            // en « nouveau » à son auteur dès sa publication.
            $this->reads->markRead($userId, $topicId, $postId);

            $this->notifier->mentions($content, $userId, $topicId, $title);

            // Le badge « bavard » se gagne au nombre de messages : sans cette
            // réévaluation, il n'était décerné qu'au hasard d'un mouvement de
            // réputation, seul autre déclencheur existant.
            $this->rewards->onForumActivity($userId);

            return $topicId;
        });
    }

    /**
     * Répond à un sujet.
     *
     * @param array<string, mixed> $topic
     * @return int Identifiant du message créé.
     * @throws ForbiddenException Si le sujet est verrouillé.
     */
    public function reply(int $userId, string $actorName, array $topic, string $content): int
    {
        $this->assertCanPost($userId);

        if ((int) $topic['is_locked'] === 1) {
            throw new ForbiddenException('Ce sujet est verrouillé.');
        }

        $content = trim($content);

        return $this->connection->transaction(function () use ($userId, $actorName, $topic, $content): int {
            $topicId = (int) $topic['id'];

            $postId = $this->posts->create($topicId, $userId, $content, $this->renderer->render($content));
            $this->attachments->linkToPost($postId, $userId, $content);

            $this->topics->incrementPostCount($topicId);
            $this->topics->refreshLastPost($topicId, $userId);
            $this->counters->refresh((int) $topic['forum_id']);

            // Sa propre réponse ne doit pas rendre le sujet non lu pour soi.
            $this->reads->markRead($userId, $topicId, $postId);

            $this->notifier->replyPosted($userId, $actorName, $topic, $postId);
            $this->notifier->mentions($content, $userId, $topicId, (string) $topic['title']);

            $this->rewards->onForumActivity($userId);

            return $postId;
        });
    }

    /**
     * Corrige un message : contenu et rendu sont régénérés ensemble.
     *
     * @param array<string, mixed> $post
     */
    public function editPost(array $post, string $content, int $editorId): void
    {
        $content = trim($content);
        $rendered = $this->renderer->render($content);
        $postId = (int) $post['id'];
        $topicId = (int) $post['topic_id'];

        $this->connection->transaction(function () use ($post, $postId, $topicId, $content, $rendered, $editorId): void {
            $this->posts->updateContent($postId, $content, $rendered, $editorId);

            // Une image retirée du texte cesse d'être rattachée, une image
            // ajoutée le devient : on rejoue le rattachement.
            $this->attachments->linkToPost($postId, (int) $post['author_id'], $content);

            $this->notifier->mentions($content, $editorId, $topicId, $this->topicTitle($topicId));
        });
    }

    /**
     * Supprime un message ; si c'est le premier, le sujet entier disparaît.
     *
     * @param array<string, mixed> $topic
     * @param array<string, mixed> $post
     */
    public function deletePost(array $topic, array $post, int $staffId): void
    {
        $this->connection->transaction(function () use ($topic, $post): void {
            $postId = (int) $post['id'];
            $topicId = (int) $topic['id'];

            $this->notifications->deleteForPost($postId);
            $this->attachments->deletePostAttachments($postId);

            // Avant de perdre le message : les points qu'il a rapportés n'ont
            // plus de justification. Les laisser rendrait le score irréparable.
            $this->reputation->forgetPost($postId);

            $this->posts->delete($postId);

            // Un signalement dont l'objet n'existe plus resterait ouvert pour
            // toujours dans la file de modération, sans rien à examiner.
            $this->reports->closeForDeletedSubject('forum_post', $postId);

            if ((int) $post['is_first'] === 1) {
                $this->topics->delete($topicId);
                $this->reports->closeForDeletedSubject('forum_topic', $topicId);
                $this->notifications->deleteForTopic($topicId);
            } else {
                $this->topics->decrementPostCount($topicId);
                $latest = $this->posts->latestForTopic($topicId);

                if ($latest !== null) {
                    $this->topics->setLastPost($topicId, (int) $latest['author_id'], (string) $latest['created_at']);
                }
            }

            $this->counters->refresh((int) $topic['forum_id']);
        });

        // Le retrait d'un contenu engage le site : il doit rester traçable,
        // même quand le staff l'exerce via la permission forum.delete.
        $this->log->record(
            $staffId,
            (int) $post['is_first'] === 1 ? 'forum.topic_deleted' : 'forum.post_deleted',
            'forum_topic',
            (int) $topic['id'],
            sprintf(
                '« %s » %s (auteur : %s)',
                (string) $topic['title'],
                (int) $post['is_first'] === 1 ? 'supprimé avec son sujet' : 'supprimé',
                (string) ($post['author_name'] ?? (string) $post['author_id']),
            ),
        );
    }

    private function topicTitle(int $topicId): string
    {
        $topic = $this->topics->findById($topicId);

        return $topic !== null ? (string) $topic['title'] : '';
    }
}
