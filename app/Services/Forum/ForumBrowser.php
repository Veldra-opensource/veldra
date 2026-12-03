<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\ForumCategoryRepository;
use AtlasTorrent\Repositories\ForumForumRepository;
use AtlasTorrent\Repositories\ForumPostReactionRepository;
use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\ForumSubscriptionRepository;
use AtlasTorrent\Repositories\ForumTopicReadRepository;
use AtlasTorrent\Repositories\ForumTopicRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\PermissionService;

/**
 * Consultation du forum : accueil, listes, fils, recherche.
 *
 * Côté lecture uniquement — aucune écriture métier ici, hormis le compteur de
 * vues qu'incrémente l'ouverture d'un sujet.
 *
 * Les droits d'édition sont précalculés par message : la vue affiche, elle ne
 * teste pas de permission (CLAUDE.md).
 */
final class ForumBrowser
{
    private const URL_TOPIC = '/forum/sujets/%d';

    public function __construct(
        private readonly Config $config,
        private readonly ForumCategoryRepository $categories,
        private readonly ForumForumRepository $forums,
        private readonly ForumTopicRepository $topics,
        private readonly ForumPostRepository $posts,
        private readonly ForumSubscriptionRepository $subscriptions,
        private readonly ForumPostReactionRepository $reactions,
        private readonly ForumTopicReadRepository $reads,
        private readonly PermissionService $permissions,
        private readonly ForumRenderer $renderer,
        private readonly ?NotificationService $notifications = null,
    ) {
    }

    /**
     * Accueil : catégories, forums et compteurs.
     *
     * @return array<int, array{id: int, name: string, slug: string, description: string|null, forums: array<int, mixed>}>
     */
    public function index(int $userId = 0): array
    {
        $unread = $userId > 0 ? $this->reads->unreadCountByForum($userId) : [];
        $categories = [];

        foreach ($this->categories->indexWithForums() as $row) {
            $categoryId = (int) $row['category_id'];

            $categories[$categoryId] ??= [
                'id' => $categoryId,
                'name' => (string) $row['category_name'],
                'slug' => (string) $row['category_slug'],
                'description' => $row['category_description'] !== null ? (string) $row['category_description'] : null,
                'forums' => [],
            ];

            $categories[$categoryId]['forums'][] = [
                'id' => (int) $row['forum_id'],
                'name' => (string) $row['forum_name'],
                'slug' => (string) $row['forum_slug'],
                'description' => $row['forum_description'] !== null ? (string) $row['forum_description'] : null,
                'topic_count' => (int) $row['topic_count'],
                'post_count' => (int) $row['post_count'],
                'last_topic_id' => $row['last_topic_id'] !== null ? (int) $row['last_topic_id'] : null,
                'last_topic_title' => $row['last_topic_title'] !== null ? (string) $row['last_topic_title'] : null,
                'last_post_at' => $row['last_post_at'] !== null ? (string) $row['last_post_at'] : null,
                'last_poster_name' => $row['last_poster_name'] !== null ? (string) $row['last_poster_name'] : null,
                'unread_count' => $unread[(int) $row['forum_id']] ?? 0,
            ];
        }

        return array_values($categories);
    }

    /**
     * Liste paginée des sujets d'un forum.
     *
     * @param array<string, mixed> $forum
     * @return array<string, mixed>
     */
    public function forumTopics(array $forum, int $page, int $userId = 0): array
    {
        $perPage = $this->topicPerPage();
        $total = $this->topics->countByForum((int) $forum['id']);

        return [
            'items' => $this->topics->paginateByForum((int) $forum['id'], $perPage, ($page - 1) * $perPage, $userId),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Fil d'un sujet : messages paginés, réactions, abonnement.
     *
     * @param array<string, mixed> $topic
     * @return array<string, mixed>
     */
    public function topic(array $topic, int $page, int $userId): array
    {
        $topicId = (int) $topic['id'];
        $perPage = $this->postPerPage();
        $total = $this->posts->countByTopic($topicId);

        // Relevé avant toute écriture du pointeur : après, il n'y aurait plus
        // rien de non lu à désigner.
        $firstUnreadId = $userId > 0 ? $this->reads->firstUnreadPostId($userId, $topicId) : null;

        $items = $this->posts->paginateByTopic($topicId, $perPage, ($page - 1) * $perPage);

        $this->topics->incrementViews($topicId);

        // Consulter une page vaut lecture jusqu'à son dernier message. Le
        // pointeur ne recule jamais (voir markRead), donc revenir sur une page
        // ancienne ne remet pas le sujet en non lu.
        $lastVisibleId = $items === [] ? 0 : (int) end($items)['id'];

        if ($userId > 0 && $lastVisibleId > 0) {
            $this->reads->markRead($userId, $topicId, $lastVisibleId);
        }

        // Réponses, mentions, meilleure réponse : le sujet est sous les yeux.
        $this->notifications?->markSeen($userId, 'topic', $topicId);

        $hasEditAny = $this->permissions->has($userId, 'forum.edit_any');
        $hasEditOwn = $this->permissions->has($userId, 'forum.edit_own');
        $hasDelete = $this->permissions->has($userId, 'forum.delete');

        foreach ($items as $index => $post) {
            $isAuthor = (int) $post['author_id'] === $userId;
            $items[$index]['can_edit'] = $hasEditAny || ($isAuthor && $hasEditOwn);
            $items[$index]['can_delete'] = $hasDelete;
        }

        $postIds = array_map(static fn (array $post): int => (int) $post['id'], $items);

        return [
            'items' => $items,
            'my_reactions' => $this->reactions->mineForPosts($postIds, $userId),
            'reaction_counts' => $this->reactions->countsForPosts($postIds),
            'subscribed' => $this->subscriptions->isSubscribed($topicId, $userId),
            'first_unread_id' => $firstUnreadId,
            'can_moderate' => $this->permissions->has($userId, 'forum.moderate'),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Recherche de sujets.
     *
     * @return array<string, mixed>
     */
    public function search(string $query, int $page): array
    {
        $perPage = $this->topicPerPage();
        $pattern = trim($query);
        $total = $this->topics->countSearch($pattern);

        return [
            'query' => $pattern,
            'items' => $this->topics->search($pattern, $perPage, ($page - 1) * $perPage),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Forums cibles du formulaire « déplacer un sujet ».
     *
     * @return array<int, array{slug: string, name: string, category: string}>
     */
    public function forumOptions(): array
    {
        $options = [];

        foreach ($this->categories->indexWithForums() as $row) {
            $options[] = [
                'slug' => (string) $row['forum_slug'],
                'name' => (string) $row['forum_name'],
                'category' => (string) $row['category_name'],
            ];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     * @throws NotFoundException
     */
    public function forumBySlug(string $slug): array
    {
        return $this->forums->findActiveBySlug($slug) ?? throw new NotFoundException();
    }

    /**
     * @return array<string, mixed>
     * @throws NotFoundException
     */
    public function topicById(int $id): array
    {
        return $this->topics->findById($id) ?? throw new NotFoundException();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function postById(int $id): ?array
    {
        return $this->posts->findById($id);
    }

    /** Total des réactions d'un message, tous types confondus. */
    public function postLikeCount(int $postId): int
    {
        $post = $this->posts->findById($postId);

        return $post !== null ? (int) $post['like_count'] : 0;
    }

    /**
     * Nombre de réactions de chaque type sur un message.
     *
     * @return array<string, int> réaction => nombre
     */
    public function postReactionCounts(int $postId): array
    {
        return $this->reactions->countsForPosts([$postId])[(string) $postId] ?? [];
    }

    /**
     * Un utilisateur peut-il modifier ce message ?
     *
     * @param array<string, mixed> $post
     */
    public function canEditPost(array $post, int $userId): bool
    {
        if ($this->permissions->has($userId, 'forum.edit_any')) {
            return true;
        }

        return (int) $post['author_id'] === $userId
            && $this->permissions->has($userId, 'forum.edit_own');
    }

    /** Rendu Markdown pour l'aperçu (aucune écriture). */
    public function preview(string $content): string
    {
        return $this->renderer->render($content);
    }

    /**
     * URL d'un message, page et ancre comprises.
     */
    public function postUrl(int $topicId, int $postId, int $topicPostCount): string
    {
        $page = (int) ceil(($topicPostCount + 1) / $this->postPerPage());

        return sprintf(self::URL_TOPIC . '?page=%d#post-%d', $topicId, $page, $postId);
    }

    public function topicUrl(int $topicId): string
    {
        return sprintf(self::URL_TOPIC, $topicId);
    }

    private function topicPerPage(): int
    {
        return max(1, (int) $this->config->get('site.pagination.forum_topics', 30));
    }

    /**
     * Nouveaux messages de tout le forum, pour l'alerte « tout le forum » de
     * l'application mobile.
     *
     * @return array<int, array<string, mixed>>
     */
    public function latestPostsAfter(int $afterId, int $userId, int $limit = 15): array
    {
        return $this->posts->latestAfter($afterId, $userId, $limit);
    }

    public function latestPostId(): int
    {
        return $this->posts->latestId();
    }

    public function postPerPage(): int
    {
        return max(1, (int) $this->config->get('site.pagination.forum_posts', 20));
    }
}
