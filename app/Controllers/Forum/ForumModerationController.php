<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Forum;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Forum\ForumBrowser;
use AtlasTorrent\Services\Forum\ForumModerationService;

/**
 * Modération du forum : épingler, verrouiller, déplacer, supprimer un sujet.
 *
 * Routes protégées par RequireForumModerate ; la suppression d'un message
 * individuel reste portée par ForumController::destroy et RequireForumDelete.
 */
final class ForumModerationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly ForumBrowser $forum,
        private readonly ForumModerationService $moderation,
    ) {
        parent::__construct($view, $session);
    }

    public function togglePin(Request $request): Response
    {
        $topic = $this->forum->topicById((int) $request->route('id'));
        $this->moderation->setPinned((int) $topic['id'], (int) $topic['is_pinned'] === 0, (int) $this->auth->id());

        $this->flash(
            'success',
            (int) $topic['is_pinned'] === 0 ? 'Sujet épinglé.' : 'Sujet désépinglé.',
        );

        return $this->back($request, '/forum/sujets/' . (int) $topic['id']);
    }

    public function toggleLock(Request $request): Response
    {
        $topic = $this->forum->topicById((int) $request->route('id'));
        $this->moderation->setLocked((int) $topic['id'], (int) $topic['is_locked'] === 0, (int) $this->auth->id());

        $this->flash(
            'success',
            (int) $topic['is_locked'] === 0 ? 'Sujet verrouillé.' : 'Sujet déverrouillé.',
        );

        return $this->back($request, '/forum/sujets/' . (int) $topic['id']);
    }

    public function move(Request $request): Response
    {
        $topic = $this->forum->topicById((int) $request->route('id'));
        $target = $this->forum->forumBySlug($request->string('forum'));

        if ((int) $target['id'] === (int) $topic['forum_id']) {
            $this->flash('info', 'Le sujet est déjà dans ce forum.');

            return $this->back($request, '/forum/sujets/' . (int) $topic['id']);
        }

        $this->moderation->move($topic, (int) $target['id'], (int) $this->auth->id());
        $this->flash('success', 'Sujet déplacé.');

        return $this->redirect('/forum/sujets/' . (int) $topic['id']);
    }

    public function deleteTopic(Request $request): Response
    {
        $topic = $this->forum->topicById((int) $request->route('id'));

        $this->moderation->deleteTopic($topic, (int) $this->auth->id());
        $this->flash('success', 'Sujet supprimé.');

        return $this->redirect('/forum');
    }
}
