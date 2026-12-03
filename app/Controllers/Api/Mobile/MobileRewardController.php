<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Mobile\MobileAchievementService;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\Mobile\MobileWheelService;

/**
 * Roue de la fortune et succès, exclusifs à l'application mobile.
 *
 * Atteignable seulement avec un jeton de session mobile : un jeton d'API
 * personnel n'a pas la portée `mobile`, et le site n'expose aucune de ces
 * routes. L'application n'envoie rien d'autre que la demande de tour.
 */
final class MobileRewardController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobileWheelService $wheel,
        private readonly MobileAchievementService $achievements,
        private readonly UserRepository $users,
    ) {
    }

    public function wheel(): Response
    {
        return new JsonResponse($this->wheel->status($this->guard->userId()));
    }

    public function spin(): Response
    {
        $userId = $this->guard->userId();

        try {
            $resultat = $this->wheel->spin($userId);
        } catch (HttpException $refus) {
            return new JsonResponse(['error' => 'refuse', 'message' => $refus->getMessage()], $refus->status());
        }

        $user = $this->users->findById($userId);

        return new JsonResponse($resultat + [
            'balance' => $user?->bonusPoints ?? 0.0,
            'wheel' => $this->wheel->status($userId),
        ]);
    }

    public function achievements(): Response
    {
        return new JsonResponse(['achievements' => $this->achievements->catalog($this->guard->userId())]);
    }
}
