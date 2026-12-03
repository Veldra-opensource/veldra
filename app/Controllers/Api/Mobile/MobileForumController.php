<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Controllers\Forum\ForumController;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Forum\ForumBrowser;
use AtlasTorrent\Services\Forum\ForumEngagementService;
use AtlasTorrent\Services\Forum\ForumModerationService;
use AtlasTorrent\Services\Forum\ForumPostService;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\Mobile\MobilePresenter;

/**
 * Forum, côté application mobile : les mêmes actions que le site.
 *
 * Chaque route revérifie la permission du compte porté par le jeton
 * (MobileGuard) ; les règles fines (auteur, délai de modification, solution)
 * restent celles des services du forum, qui lèvent ForbiddenException.
 */
final class MobileForumController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobilePresenter $present,
        private readonly ForumBrowser $forum,
        private readonly ForumPostService $posts,
        private readonly ForumEngagementService $engagement,
        private readonly ForumModerationService $moderation,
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

        $moderateur = $this->guard->can('forum.moderate');

        return new JsonResponse([
            'topic' => $this->present->topic($topic, $thread, $userId),
            'reaction_labels' => MobilePresenter::FORUM_REACTIONS,
            'can_reply' => $this->guard->can('forum.reply') && !(bool) ($topic['is_locked'] ?? false),
            'can_moderate' => $moderateur,
            'move_targets' => $moderateur ? $this->forum->forumOptions() : [],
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
        [, $post] = $this->postWithTopic($request);

        return new JsonResponse([
            'liked' => $this->engagement->toggleReaction($userId, $post, 'like'),
            'likes' => $this->forum->postReactionCounts((int) $post['id'])['like'] ?? 0,
        ]);
    }

    /**
     * Réaction au choix (J'aime, Utile, Merci), comme les boutons du site.
     * Le service refuse une réaction inconnue ou sur son propre message.
     */
    public function react(Request $request): Response
    {
        $userId = $this->guard->require('forum.reply');
        [, $post] = $this->postWithTopic($request);
        $type = $request->string('reaction', 'like');
        $actif = $this->engagement->toggleReaction($userId, $post, $type);

        return new JsonResponse([
            'reaction' => $type,
            'mine' => $actif,
            'counts' => $this->forum->postReactionCounts((int) $post['id']),
        ]);
    }

    public function search(Request $request): Response
    {
        $this->guard->require('forum.view');
        $query = trim($request->string('q'));

        if (mb_strlen($query) < 2) {
            return new JsonResponse(['items' => [], 'page' => 1, 'pages' => 1, 'total' => 0]);
        }

        return new JsonResponse($this->present->topics(
            $this->forum->search(mb_substr($query, 0, 100), max(1, (int) $request->query('page', 1))),
        ));
    }

    /**
     * Modifie un message : son auteur dans le délai permis, ou un modérateur
     * (ForumBrowser::canEditPost, la même règle que sur le site).
     */
    public function update(Request $request): Response
    {
        $userId = $this->guard->require('forum.reply');
        [, $post] = $this->postWithTopic($request);

        if (!$this->forum->canEditPost($post, $userId)) {
            throw new ForbiddenException('Vous ne pouvez pas modifier ce message.');
        }

        $data = Validator::make($request->all(), ['content' => ForumController::RULES_CONTENT])->validate();
        $this->posts->editPost($post, (string) $data['content'], $userId);

        return new JsonResponse(['ok' => true]);
    }

    public function destroy(Request $request): Response
    {
        $userId = $this->guard->require('forum.delete');
        [$topic, $post] = $this->postWithTopic($request);
        $this->posts->deletePost($topic, $post, $userId);

        return new JsonResponse(['ok' => true]);
    }

    public function solution(Request $request): Response
    {
        $userId = $this->guard->require('forum.reply');
        [$topic, $post] = $this->postWithTopic($request);

        return new JsonResponse(['solution' => $this->engagement->toggleSolution($userId, $topic, $post)]);
    }

    public function subscribe(Request $request): Response
    {
        $userId = $this->guard->require('forum.reply');
        $topic = $this->forum->topicById((int) $request->route('id'));

        return new JsonResponse(['subscribed' => $this->engagement->toggleSubscription($userId, (int) $topic['id'])]);
    }

    public function pin(Request $request): Response
    {
        $userId = $this->guard->require('forum.moderate');
        $topic = $this->forum->topicById((int) $request->route('id'));
        $pinned = (int) $topic['is_pinned'] === 0;
        $this->moderation->setPinned((int) $topic['id'], $pinned, $userId);

        return new JsonResponse(['pinned' => $pinned]);
    }

    public function lock(Request $request): Response
    {
        $userId = $this->guard->require('forum.moderate');
        $topic = $this->forum->topicById((int) $request->route('id'));
        $locked = (int) $topic['is_locked'] === 0;
        $this->moderation->setLocked((int) $topic['id'], $locked, $userId);

        return new JsonResponse(['locked' => $locked]);
    }

    public function move(Request $request): Response
    {
        $userId = $this->guard->require('forum.moderate');
        $topic = $this->forum->topicById((int) $request->route('id'));
        $target = $this->forum->forumBySlug($request->string('forum'));

        if ((int) $target['id'] !== (int) $topic['forum_id']) {
            $this->moderation->move($topic, (int) $target['id'], $userId);
        }

        return new JsonResponse(['ok' => true]);
    }

    public function deleteTopic(Request $request): Response
    {
        $userId = $this->guard->require('forum.moderate');
        $this->moderation->deleteTopic($this->forum->topicById((int) $request->route('id')), $userId);

        return new JsonResponse(['ok' => true]);
    }

    /**
     * Message appartenant bien au sujet de l'URL : un identifiant pris dans un
     * autre sujet (privé, verrouillé…) ne doit jamais passer.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function postWithTopic(Request $request): array
    {
        $topic = $this->forum->topicById((int) $request->route('id'));
        $post = $this->forum->postById((int) $request->route('postId'));

        if ($post === null || (int) $post['topic_id'] !== (int) $topic['id']) {
            throw new NotFoundException('Message introuvable.');
        }

        return [$topic, $post];
    }
}
