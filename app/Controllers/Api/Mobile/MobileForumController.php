<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Controllers\Forum\ForumController;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Forum\ForumBrowser;
use AtlasTorrent\Services\Forum\ForumEngagementService;
use AtlasTorrent\Services\Forum\ForumPostService;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\Mobile\MobilePresenter;

/**
 * Forum, côté application mobile : lecture, réponse, nouveau sujet, « j'aime ».
 *
 * La modération reste sur le site, où elle profite de la re-vérification du
 * code secret des actions sensibles.
 */
final class MobileForumController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobilePresenter $present,
        private readonly ForumBrowser $forum,
        private readonly ForumPostService $posts,
        private readonly ForumEngagementService $engagement,
        private readonly UserRepository $users,
    ) {
    }

    public function index(): Response
    {
        $userId = $this->guard->require('forum.view');

        return new JsonResponse([
            'categories' => $this->present->forumIndex($this->forum->index($userId)),
            'can_create_topic' => $this->guard->can('forum.create_topic'),
        ]);
    }

    public function forum(Request $request): Response
    {
        $userId = $this->guard->require('forum.view');
        $forum = $this->forum->forumBySlug((string) $request->route('slug'));

        return new JsonResponse([
            'forum' => $this->present->forum($forum),
            'topics' => $this->present->topics(
                $this->forum->forumTopics($forum, max(1, (int) $request->query('page', 1)), $userId),
            ),
            'can_create_topic' => $this->guard->can('forum.create_topic'),
        ]);
    }

    public function topic(Request $request): Response
    {
        $userId = $this->guard->require('forum.view');
        $topic = $this->forum->topicById((int) $request->route('id'));
        $thread = $this->forum->topic($topic, $this->page($topic, (int) $request->query('page', 1)), $userId);

        return new JsonResponse([
            'topic' => $this->present->topic($topic, $thread),
            'can_reply' => $this->guard->can('forum.reply') && !(bool) ($topic['is_locked'] ?? false),
        ]);
    }

    public function reply(Request $request): Response
    {
        $userId = $this->guard->require('forum.reply');
        $user = $this->users->findById($userId) ?? throw new NotFoundException('Compte introuvable.');
        $topic = $this->forum->topicById((int) $request->route('id'));
        $data = Validator::make($request->all(), ['content' => ForumController::RULES_CONTENT])->validate();

        $postId = $this->posts->reply($userId, $user->username, $topic, (string) $data['content']);

        return new JsonResponse(['id' => $postId]);
    }

    public function store(Request $request): Response
    {
        $userId = $this->guard->require('forum.create_topic');
        $forum = $this->forum->forumBySlug((string) $request->route('slug'));
        $data = Validator::make($request->all(), [
            'title' => ForumController::RULES_TITLE,
            'content' => ForumController::RULES_CONTENT,
        ])->validate();

        return new JsonResponse([
            'id' => $this->posts->createTopic($userId, (int) $forum['id'], (string) $data['title'], (string) $data['content']),
        ]);
    }

    /**
     * Page demandée, bornée au sujet ; 0 ouvre la dernière page.
     *
     * @param array<string, mixed> $topic
     */
    private function page(array $topic, int $page): int
    {
        $derniere = max(1, (int) ceil(((int) ($topic['post_count'] ?? 1)) / $this->forum->postPerPage()));

        return $page < 1 ? $derniere : min($page, $derniere);
    }

    public function like(Request $request): Response
    {
        $userId = $this->guard->require('forum.reply');
        $topic = $this->forum->topicById((int) $request->route('id'));
        $post = $this->forum->postById((int) $request->route('postId'));

        if ($post === null || (int) $post['topic_id'] !== (int) $topic['id']) {
            throw new NotFoundException('Message introuvable.');
        }

        return new JsonResponse([
            'liked' => $this->engagement->toggleReaction($userId, $post, 'like'),
            'likes' => $this->forum->postReactionCounts((int) $post['id'])['like'] ?? 0,
        ]);
    }
}
