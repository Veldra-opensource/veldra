<?php

declare(strict_types=1);

namespace AtlasTorrent\Middleware;

use AtlasTorrent\Core\Http\Middleware;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Messages\MessageInboxService;
use AtlasTorrent\Services\NotificationService;
use Closure;

/**
 * Met les notifications et messages non lus de l'utilisateur courant à
 * disposition des vues.
 *
 * La cloche de la barre supérieure, le fil du tableau de bord et le badge de
 * messagerie sont rendus sur toutes les pages : leur donnée doit donc être
 * partagée globalement. Sans compte, rien n'est partagé.
 */
final class ShareNotifications implements Middleware
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly NotificationService $notifications,
        private readonly MessageInboxService $messages,
        private readonly View $view,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->auth->id();

        if ($userId !== null) {
            $this->view->share('notificationCount', $this->notifications->unreadCount($userId));
            $this->view->share('notifications', $this->notifications->recent($userId, 6));
            $this->view->share('messagesUnread', $this->messages->unreadCount($userId));
        }

        return $next($request);
    }
}
