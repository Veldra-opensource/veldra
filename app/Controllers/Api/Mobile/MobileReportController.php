<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Controllers\ReportController;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\ReportService;

/**
 * Signalement d'un contenu (message du forum, sujet, message privé, membre,
 * commentaire), comme le formulaire « Signaler » du site : mêmes motifs,
 * même limite, même file pour l'équipe.
 */
final class MobileReportController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly ReportService $reports,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function reasons(): Response
    {
        $this->guard->userId();

        return new JsonResponse(['reasons' => ReportService::REASONS]);
    }

    public function store(Request $request): Response
    {
        $userId = $this->guard->userId();
        $data = Validator::make($request->all(), [
            'type' => 'required|string|max:20',
            'id' => 'required|integer|min:1',
            'reason' => 'required|string|max:30',
            'details' => 'nullable|string|max:1000',
        ], ['reason.required' => 'Choisissez un motif.'])->validate();

        if ($this->limiter->tooManyAttempts('reports:' . $userId, ReportController::MAX)) {
            throw new HttpException(429, 'Trop de signalements récents. Réessayez plus tard.');
        }

        $message = $this->reports->report(
            $userId,
            (string) $data['type'],
            (int) $data['id'],
            (string) $data['reason'],
            ($data['details'] ?? null) === null ? null : (string) $data['details'],
        );
        $this->limiter->hit('reports:' . $userId, ReportController::WINDOW);

        return new JsonResponse(['message' => $message]);
    }
}
