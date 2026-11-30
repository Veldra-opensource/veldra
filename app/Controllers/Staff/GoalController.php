<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\GoalRepository;
use AtlasTorrent\Services\GoalService;

/**
 * Objectifs du tableau de bord, gérés par la modération.
 *
 * Les objectifs sont des cibles communautaires définies par le staff
 * (publier des torrents, seeder un temps, atteindre un niveau…) ; chaque
 * membre voit sa progression sur son tableau de bord (FEATURES.md).
 */
final class GoalController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly GoalRepository $goals,
        private readonly GoalService $goalsService,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('staff.goals.index', [
            'title' => 'Objectifs',
            'active' => 'staff-goals',
            'goals' => $this->goals->all(),
            'metrics' => GoalService::METRICS,
            'periods' => GoalService::PERIODS,
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(int $id): Response
    {
        $goal = $this->goals->find($id);

        if ($goal === null) {
            $this->flash('danger', 'Cet objectif n\'existe pas.');

            return $this->redirect('/moderation/objectifs');
        }

        return $this->form($goal);
    }

    /**
     * Formulaire de création ou d'édition.
     *
     * @param array<string, mixed>|null $goal
     */
    private function form(?array $goal): Response
    {
        return $this->render('staff.goals.form', [
            'title' => $goal === null ? 'Nouvel objectif' : 'Modifier l\'objectif',
            'active' => 'staff-goals',
            'goal' => $goal,
            'metrics' => GoalService::METRICS,
            'periods' => GoalService::PERIODS,
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validated($request);

        $this->goals->insert($data);

        $this->flash('success', 'Objectif créé. Il est proposé sur les tableaux de bord.');

        return $this->redirect('/moderation/objectifs');
    }

    public function update(Request $request, int $id): Response
    {
        if ($this->goals->find($id) === null) {
            $this->flash('danger', 'Cet objectif n\'existe pas.');

            return $this->redirect('/moderation/objectifs');
        }

        $data = $this->validated($request);
        $this->goals->update($id, $data);

        $this->flash('success', 'Objectif mis à jour.');

        return $this->redirect('/moderation/objectifs');
    }

    public function destroy(int $id): Response
    {
        $this->goals->delete($id);

        $this->flash('success', 'Objectif supprimé.');

        return $this->redirect('/moderation/objectifs');
    }

    public function toggle(int $id): Response
    {
        $goal = $this->goals->find($id);

        if ($goal === null) {
            $this->flash('danger', 'Cet objectif n\'existe pas.');

            return $this->redirect('/moderation/objectifs');
        }

        $this->goals->setActive($id, (int) $goal['is_active'] !== 1);

        $this->flash('success', (int) $goal['is_active'] === 1
            ? 'Objectif désactivé : il disparaît des tableaux de bord.'
            : 'Objectif activé : il réapparaît sur les tableaux de bord.');

        return $this->redirect('/moderation/objectifs');
    }

    /**
     * Valide et normalise un formulaire d'objectif.
     *
     * @return array{title: string, description: ?string, metric: string, target: float, period: string, bonus_points: ?float, is_active: bool, sort_order: int}
     */
    private function validated(Request $request): array
    {
        $input = $this->validate($request, [
            'title' => 'required|string|between:3,190',
            'description' => 'nullable|string|max:500',
            'metric' => 'required|string|in:' . implode(',', array_keys(GoalService::METRICS)),
            'target' => 'required|numeric',
            'period' => 'required|string|in:' . implode(',', array_keys(GoalService::PERIODS)),
            'bonus_points' => 'nullable|numeric',
            'sort_order' => 'nullable|integer',
        ], [
            'title.required' => 'Donnez un titre à l\'objectif.',
            'title.between' => 'Le titre doit faire entre 3 et 190 caractères.',
            'metric.in' => 'Cette métrique n\'est pas reconnue.',
            'target.required' => 'Indiquez une cible.',
            'target.numeric' => 'La cible doit être un nombre.',
            'period.in' => 'Cette période n\'est pas reconnue.',
        ]);

        $metric = (string) $input['metric'];
        $target = (float) $input['target'];
        $period = (string) $input['period'];

        $errors = [];

        if ($target <= 0) {
            $errors['target'][] = 'La cible doit être supérieure à zéro.';
        }

        if (!$this->goalsService->isAllowedPeriod($metric, $period)) {
            $errors['period'][] = 'Cette période n\'est pas possible pour cette métrique : les compteurs cumulés (upload, seed, niveau…) ne se mesurent que « depuis toujours ».';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $bonus = $input['bonus_points'] !== null && $input['bonus_points'] !== ''
            ? (float) $input['bonus_points']
            : null;

        return [
            'title' => trim((string) $input['title']),
            'description' => $input['description'] !== null && $input['description'] !== ''
                ? trim((string) $input['description'])
                : null,
            'metric' => $metric,
            'target' => $target,
            'period' => $period,
            'bonus_points' => $bonus,
            'is_active' => true,
            'sort_order' => (int) ($input['sort_order'] ?? 0),
        ];
    }
}
