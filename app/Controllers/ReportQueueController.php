<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\ReportService;
use AtlasTorrent\Services\Staff\StaffNoteService;

/**
 * File des signalements, côté staff.
 *
 * Consulter et trancher sont deux permissions distinctes : le support peut
 * avoir besoin de voir la file sans pouvoir la clore. Les notes internes
 * obéissent à leur propre permission (moderation.notes).
 */
final class ReportQueueController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly ReportService $reports,
        private readonly StaffNoteService $notes,
        private readonly NotificationService $notifications,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $this->notifications->markQueueSeen((int) $this->auth->id(), 'report.submitted');

        return $this->render('reports.queue', [
            'title' => 'Signalements',
            'active' => 'reports',
            'queue' => $this->reports->queue(
                $request->string('statut', 'open'),
                max(1, $request->integer('page', 1) ?? 1),
            ),
            'reasons' => ReportService::REASONS,
        ]);
    }

    public function show(Request $request): Response
    {
        $reportId = (int) $request->route('id');

        return $this->render('reports.detail', [
            'title' => 'Signalement',
            'active' => 'reports',
            'report' => $this->reports->detail($reportId),
            'reasons' => ReportService::REASONS,
            'notes' => $this->notes->forReport($reportId),
        ]);
    }

    public function close(Request $request): Response
    {
        $data = $this->validate($request, [
            'decision' => 'required|in:handled,rejected',
            'resolution' => 'nullable|string|max:255',
        ]);

        $this->reports->close(
            (int) $request->route('id'),
            (int) $this->auth->id(),
            (string) $data['decision'] === 'handled',
            $data['resolution'] === null ? null : (string) $data['resolution'],
        );

        $this->flash('success', 'Signalement traité.');

        return $this->back($request, '/moderation/signalements');
    }

    public function addNote(Request $request): Response
    {
        $data = $this->validate($request, [
            'note' => 'required|string|max:2000',
        ]);

        $this->notes->add(
            (int) $request->route('id'),
            (int) $this->auth->id(),
            (string) $data['note'],
        );

        $this->flash('success', 'Note ajoutée.');

        return $this->back($request, '/moderation/signalements/' . (int) $request->route('id'));
    }

    public function deleteNote(Request $request): Response
    {
        $this->notes->delete((int) $request->route('noteId'));

        $this->flash('success', 'Note supprimée.');

        return $this->back($request, '/moderation/signalements/' . (int) $request->route('id'));
    }
}
