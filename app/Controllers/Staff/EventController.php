<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\EventRepository;
use AtlasTorrent\Services\EventService;

/**
 * Événements et concours communautaires, gérés par la modération.
 *
 * Le staff ouvre un concours sur une période bornée et fixe les prix ;
 * le classement se calcule sur des actions datées (publications, messages,
 * commentaires, points bonus gagnés). Aucune métrique à historique temporel :
 * la Zero Log ne conserve pas ces séries (FEATURES.md).
 */
final class EventController extends Controller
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
        $events = array_map(function (array $event): array {
            $state = $this->eventsService->stateOf($event);

            $event['state'] = $state;
            $event['type_label'] = EventService::TYPES[(string) $event['type']]['label'] ?? (string) $event['type'];
            $event['state_label'] = match ($state) {
                'upcoming' => 'À venir',
                'running' => 'En cours',
                'finished' => 'Clôturé',
                'cancelled' => 'Annulé',
                default => 'Passé',
            };

            return $event;
        }, $this->events->all());

        return $this->render('staff.events.index', [
            'title' => 'Événements',
            'active' => 'staff-events',
            'events' => $events,
            'types' => EventService::TYPES,
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(int $id): Response
    {
        $event = $this->events->find($id);

        if ($event === null) {
            $this->flash('danger', 'Cet événement n\'existe pas.');

            return $this->redirect('/moderation/evenements');
        }

        return $this->form($event);
    }

    /**
     * Formulaire de création ou d'édition.
     *
     * @param array<string, mixed>|null $event
     */
    private function form(?array $event): Response
    {
        return $this->render('staff.events.form', [
            'title' => $event === null ? 'Nouvel événement' : 'Modifier l\'événement',
            'active' => 'staff-events',
            'event' => $event,
            'types' => EventService::TYPES,
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validated($request);

        $this->events->insert($data);

        $this->flash('success', 'Événement créé. Il apparaît sur la page publique et les tableaux de bord.');

        return $this->redirect('/moderation/evenements');
    }

    public function update(Request $request, int $id): Response
    {
        $event = $this->events->find($id);

        if ($event === null) {
            $this->flash('danger', 'Cet événement n\'existe pas.');

            return $this->redirect('/moderation/evenements');
        }

        if ($event['status'] === EventRepository::STATUS_ENDED) {
            $this->flash('danger', 'Un concours clôturé ne se modifie plus.');

            return $this->redirect('/moderation/evenements');
        }

        $data = $this->validated($request);
        $this->events->update($id, $data);

        $this->flash('success', 'Événement mis à jour.');

        return $this->redirect('/moderation/evenements');
    }

    public function destroy(int $id): Response
    {
        $event = $this->events->find($id);

        if ($event === null) {
            $this->flash('danger', 'Cet événement n\'existe pas.');

            return $this->redirect('/moderation/evenements');
        }

        if ($event['status'] === EventRepository::STATUS_ENDED) {
            $this->flash('danger', 'Un concours clôturé ne se supprime pas : ses récompenses ont été versées.');

            return $this->redirect('/moderation/evenements');
        }

        $this->events->delete($id);

        $this->flash('success', 'Événement supprimé.');

        return $this->redirect('/moderation/evenements');
    }

    public function cancel(int $id): Response
    {
        $event = $this->events->find($id);

        if ($event === null) {
            $this->flash('danger', 'Cet événement n\'existe pas.');

            return $this->redirect('/moderation/evenements');
        }

        if ($event['status'] === EventRepository::STATUS_ENDED) {
            $this->flash('danger', 'Un concours clôturé ne s\'annule pas.');

            return $this->redirect('/moderation/evenements');
        }

        $this->events->cancel($id);

        $this->flash('success', 'Événement annulé : il disparaît des pages publiques.');

        return $this->redirect('/moderation/evenements');
    }

    public function close(int $id): Response
    {
        $event = $this->events->find($id);

        if ($event === null) {
            $this->flash('danger', 'Cet événement n\'existe pas.');

            return $this->redirect('/moderation/evenements');
        }

        $credited = $this->eventsService->close($id);

        $this->flash('success', $credited > 0
            ? sprintf('Concours clôturé : %d récompense(s) versée(s) en points bonus.', $credited)
            : 'Concours clôturé. Aucune récompense n\'était configurée.');

        return $this->redirect('/moderation/evenements');
    }

    /**
     * Valide et normalise un formulaire d'événement.
     *
     * @return array{type: string, title: string, description: ?string, starts_at: string, ends_at: string, prize_first: ?float, prize_second: ?float, prize_third: ?float}
     */
    private function validated(Request $request): array
    {
        $input = $this->validate($request, [
            'type' => 'required|string|in:' . implode(',', array_keys(EventService::TYPES)),
            'title' => 'required|string|between:3,190',
            'description' => 'nullable|string|max:2000',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date',
            'prize_first' => 'nullable|numeric',
            'prize_second' => 'nullable|numeric',
            'prize_third' => 'nullable|numeric',
        ], [
            'type.required' => 'Choisissez un type de concours.',
            'type.in' => 'Ce type de concours n\'est pas reconnu.',
            'title.required' => 'Donnez un titre à l\'événement.',
            'title.between' => 'Le titre doit faire entre 3 et 190 caractères.',
            'starts_at.required' => 'Indiquez une date de début.',
            'starts_at.date' => 'La date de début n\'est pas valide.',
            'ends_at.required' => 'Indiquez une date de fin.',
            'ends_at.date' => 'La date de fin n\'est pas valide.',
        ]);

        $debut = (string) $input['starts_at'];
        $fin = (string) $input['ends_at'];

        $errors = [];

        if (strtotime($fin) !== false && strtotime($debut) !== false && strtotime($fin) <= strtotime($debut)) {
            $errors['ends_at'][] = 'La date de fin doit être postérieure à la date de début.';
        }

        foreach (['prize_first', 'prize_second', 'prize_third'] as $prize) {
            if ($input[$prize] !== null && $input[$prize] !== '' && (float) $input[$prize] < 0) {
                $errors[$prize][] = 'Une récompense ne peut pas être négative.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'type' => (string) $input['type'],
            'title' => trim((string) $input['title']),
            'description' => $input['description'] !== null && $input['description'] !== ''
                ? trim((string) $input['description'])
                : null,
            'starts_at' => date('Y-m-d H:i:s', (int) strtotime($debut)),
            'ends_at' => date('Y-m-d H:i:s', (int) strtotime($fin)),
            'prize_first' => $this->nullableNumber($input['prize_first']),
            'prize_second' => $this->nullableNumber($input['prize_second']),
            'prize_third' => $this->nullableNumber($input['prize_third']),
        ];
    }

    private function nullableNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }
}
