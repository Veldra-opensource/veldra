<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Services\Mobile\MobileBugReportService;
use AtlasTorrent\Services\Mobile\MobileGuard;

/**
 * Rapport de bug intégré à l'application : le serveur crée l'issue GitHub.
 */
final class MobileBugReportController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobileBugReportService $reports,
    ) {
    }

    public function status(): Response
    {
        $this->guard->userId();

        return new JsonResponse([
            'enabled' => $this->reports->enabled(),
            'max_per_hour' => MobileBugReportService::MAX_PER_HOUR,
            'title_max' => MobileBugReportService::TITLE_MAX,
            'description_max' => MobileBugReportService::DESCRIPTION_MAX,
            'log_max' => MobileBugReportService::LOG_MAX,
        ]);
    }

    public function store(Request $request): Response
    {
        $userId = $this->guard->userId();

        try {
            $issue = $this->reports->submit($userId, [
                'title' => $request->string('title'),
                'description' => $request->string('description'),
                'steps' => $request->string('steps'),
                'app_version' => $request->string('app_version'),
                'platform' => $request->string('platform'),
                'device' => $request->string('device'),
                'screen' => $request->string('screen'),
                'log' => $request->string('log'),
            ]);
        } catch (HttpException $refus) {
            return new JsonResponse(['error' => 'refuse', 'message' => $refus->getMessage()], $refus->status());
        }

        return new JsonResponse($issue + ['message' => sprintf('Merci ! Le rapport n°%d a été créé.', $issue['number'])], 201);
    }
}
