<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\PushSubscriptionRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PushService;

/**
 * Abonnement et désabonnement Web Push.
 *
 * Le navigateur s'inscrit auprès du service worker, puis envoie son abonnement
 * (endpoint + clés) à ces endpoints. La clé publique VAPID est aussi servie
 * pour que le navigateur puisse s'inscrire auprès du push service.
 */
final class PushController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly SettingRepository $settings,
    ) {
        parent::__construct($view, $session);
    }

    /**
     * Clé publique VAPID pour l'abonnement côté navigateur.
     */
    public function publicKey(): JsonResponse
    {
        $key = (string) ($this->settings->value('push.vapid_public_key') ?? '');

        return $this->json(['publicKey' => $key]);
    }

    /**
     * Enregistre un abonnement push.
     */
    public function subscribe(Request $request): JsonResponse
    {
        $userId = (int) $this->auth->id();

        if ($userId === 0) {
            return $this->json(['error' => 'Non authentifié'], 401);
        }

        $data = $this->validate($request, [
            'endpoint' => 'required|string|max:2048',
            'keys.p256dh' => 'required|string|max:256',
            'keys.auth' => 'required|string|max:128',
        ]);

        if (!PushService::validEndpoint((string) $data['endpoint'])) {
            return $this->json(['error' => 'Service de notifications non pris en charge.'], 422);
        }

        $this->subscriptions->subscribe(
            $userId,
            (string) $data['endpoint'],
            (string) $data['keys']['p256dh'],
            (string) $data['keys']['auth'],
        );

        return $this->json(['ok' => true]);
    }

    /**
     * Supprime un abonnement push.
     */
    public function unsubscribe(Request $request): JsonResponse
    {
        $userId = (int) $this->auth->id();

        if ($userId === 0) {
            return $this->json(['error' => 'Non authentifié'], 401);
        }

        $data = $this->validate($request, [
            'endpoint' => 'required|string|max:2048',
        ]);

        $this->subscriptions->unsubscribe($userId, (string) $data['endpoint']);

        return $this->json(['ok' => true]);
    }
}
