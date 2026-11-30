<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Repositories\ForumSubscriptionRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Notifications du forum.
 *
 * Qui prévenir et avec quel texte : réunir cette politique en un seul endroit
 * évite qu'une nouvelle action oublie d'avertir quelqu'un, ou le prévienne
 * deux fois.
 */
final class ForumNotifier
{
    public function __construct(
        private readonly NotificationService $notifier,
        private readonly ForumSubscriptionRepository $subscriptions,
        private readonly UserRepository $users,
        private readonly ForumRenderer $renderer,
        private readonly ForumBrowser $browser,
    ) {
    }

    /**
     * Prévient les abonnés au sujet et son créateur d'une nouvelle réponse.
     *
     * La liste est dédoublonnée : le créateur est souvent aussi abonné, et il
     * ne doit recevoir qu'une notification.
     *
     * @param array<string, mixed> $topic
     */
    public function replyPosted(int $actorId, string $actorName, array $topic, int $postId): void
    {
        $topicId = (int) $topic['id'];

        $recipients = array_unique([
            ...$this->subscriptions->subscriberIds($topicId),
            (int) $topic['author_id'],
        ]);

        $title = sprintf('%s a répondu dans « %s »', $actorName, (string) $topic['title']);
        $url = $this->browser->postUrl($topicId, $postId, (int) $topic['post_count']);

        foreach ($recipients as $recipientId) {
            $this->notifier->notify(
                $recipientId,
                'forum.reply',
                $title,
                $url,
                actorId: $actorId,
                subjectType: 'topic',
                subjectId: $topicId,
            );
        }
    }

    /**
     * Prévient les membres mentionnés dans un contenu.
     */
    public function mentions(string $content, int $actorId, int $topicId, string $topicTitle): void
    {
        foreach ($this->renderer->mentionedUsers($content) as $username) {
            $user = $this->users->findByUsername($username);

            if ($user === null) {
                continue;
            }

            $this->notifier->notify(
                $user->id,
                'forum.mention',
                sprintf('Vous avez été mentionné dans « %s »', $topicTitle),
                $this->browser->topicUrl($topicId),
                actorId: $actorId,
                subjectType: 'topic',
                subjectId: $topicId,
            );
        }
    }
}
