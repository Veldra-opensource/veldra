<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\EventRepository;
use AtlasTorrent\Services\EventService;

/**
 * Page publique des événements et concours.
 *
 * Le classement d'un concours en cours est un instantané : il se calcule à
 * chaque lecture sur la période bornée, il ne se stocke pas (Zero Log).
 */
final class EventsController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly EventRepository $events,
        private readonly EventService $eventsService,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        $grouped = ['running' => [], 'upcoming' => [], 'finished' => []];

        foreach ($this->events->all() as $event) {
            $state = $this->eventsService->stateOf($event);

            $item = [
                'id' => (int) $event['id'],
                'type' => (string) $event['type'],
                'type_label' => EventService::TYPES[(string) $event['type']]['label'] ?? (string) $event['type'],
                'title' => (string) $event['title'],
                'description' => $event['description'] !== null ? (string) $event['description'] : null,
                'starts_at' => (string) $event['starts_at'],
                'ends_at' => (string) $event['ends_at'],
                'state' => $state,
            ];

            if ($state === 'upcoming' || $state === 'running' || $state === 'finished') {
                $item['ranking'] = $this->eventsService->ranking((int) $event['id'], 20);
            }

            if ($state === 'running') {
                $grouped['running'][] = $item;
            } elseif ($state === 'upcoming') {
                $grouped['upcoming'][] = $item;
            } elseif ($state === 'finished') {
                $grouped['finished'][] = $item;
            }
        }

        return $this->render('events.index', [
            'title' => 'Événements',
            'active' => 'events',
            'groups' => $grouped,
        ]);
    }
}
