<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\ReportService;

/**
 * Dépôt d'un signalement par un membre.
 *
 * Le traitement par le staff relève de ReportQueueController.
 */
final class ReportController extends Controller
{
    /** Fenêtre et quota : un signalement alerte, il ne sert pas à harceler. */
    private const WINDOW = 3600;
    private const MAX = 10;

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly ReportService $reports,
        private readonly RateLimiter $limiter,
    ) {
        parent::__construct($view, $session);
    }

    public function create(Request $request): Response
    {
        return $this->render('reports.create', [
            'title' => 'Signaler un contenu',
            'active' => '',
            'subjectType' => $request->string('type'),
            'subjectId' => $request->integer('id', 0),
            'reasons' => ReportService::REASONS,
        ]);
    }

    public function store(Request $request): Response
    {
        $userId = (int) $this->auth->id();

        $data = $this->validate($request, [
            'subject_type' => 'required|string|max:20',
            'subject_id' => 'required|integer|min:1',
            'reason' => 'required|string|max:30',
            'details' => 'nullable|string|max:1000',
        ], [
            'reason.required' => 'Choisissez un motif.',
        ]);

        if ($this->limiter->tooManyAttempts('reports:' . $userId, self::MAX)) {
            throw new HttpException(429, 'Trop de signalements récents. Réessayez plus tard.');
        }

        $message = $this->reports->report(
            $userId,
            (string) $data['subject_type'],
            (int) $data['subject_id'],
            (string) $data['reason'],
            $data['details'] === null ? null : (string) $data['details'],
        );

        $this->limiter->hit('reports:' . $userId, self::WINDOW);
        $this->flash('success', $message);

        return $this->back($request, '/');
    }
}
