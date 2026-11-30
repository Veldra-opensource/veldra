<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\Text\Slug;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\TeamRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Community\TeamService;

/**
 * Gestion complète des teams par le staff.
 *
 * Réservé à la permission `team.manage` (portée par la route) : création,
 * édition du profil, composition (ajout/retrait de membres, changement de
 * responsable), suppression, et bascule de la publication directe. Une team
 * ne se met pas elle-même en confiance ni ne se gère seule — tout passe ici
 * plutôt que par le responsable côté public (TeamController), qui reste
 * limité à sa propre team.
 */
final class TeamModerationController extends Controller
{
    private const RULES_NAME = 'required|string|min:2|max:64';
    private const RULES_DESCRIPTION = 'nullable|string|max:2000';
    private const RULES_COLOR = 'nullable|regex:/^#[0-9a-fA-F]{6}$/';

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TeamRepository $teams,
        private readonly UserRepository $users,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('staff.teams.index', [
            'title' => 'Teams',
            'active' => 'moderation',
            'teams' => $this->teams->allWithCounts(),
        ]);
    }

    public function create(): Response
    {
        return $this->render('staff.teams.form', [
            'title' => 'Nouvelle team',
            'active' => 'moderation',
            'team' => null,
            'members' => [],
            'animations' => TeamService::ANIMATIONS,
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validated($request);

        $slug = Slug::make($data['name']);

        if ($this->teams->slugExists($slug)) {
            throw new ValidationException(['name' => ['Une team porte déjà ce nom.']]);
        }

        $owner = $this->responsable($request);

        $this->teams->create($data['name'], $slug, $data['description'], $data['color'], $owner, $data['animation']);

        $this->flash('success', 'Team créée.');

        return $this->redirect('/moderation/teams');
    }

    public function edit(string $id): Response
    {
        $team = $this->findOrFail((int) $id);

        if ($team === null) {
            return $this->redirect('/moderation/teams');
        }

        return $this->render('staff.teams.form', [
            'title' => 'Modifier — ' . $team['name'],
            'active' => 'moderation',
            'team' => $team,
            'members' => $this->teams->members((int) $team['id']),
            'animations' => TeamService::ANIMATIONS,
        ]);
    }

    public function update(Request $request, string $id): Response
    {
        $teamId = (int) $id;
        $team = $this->findOrFail($teamId);

        if ($team === null) {
            return $this->redirect('/moderation/teams');
        }

        $data = $this->validated($request);

        $this->teams->updateProfile($teamId, $data['name'], $data['description'], $data['color'], $data['animation']);

        $this->flash('success', 'Team mise à jour.');

        return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
    }

    public function destroy(string $id): Response
    {
        $teamId = (int) $id;
        $team = $this->findOrFail($teamId);

        if ($team === null) {
            return $this->redirect('/moderation/teams');
        }

        $this->teams->delete($teamId);

        $this->flash('success', 'Team « ' . $team['name'] . ' » supprimée. Ses torrents sont conservés, détachés de la team.');

        return $this->redirect('/moderation/teams');
    }

    /**
     * Ajoute un membre par pseudo. Résolu côté serveur : la suggestion à la
     * frappe n'est qu'un confort, elle ne prouve rien (cf. TeamController).
     */
    public function addMember(Request $request, string $id): Response
    {
        $teamId = (int) $id;

        if ($this->findOrFail($teamId) === null) {
            return $this->redirect('/moderation/teams');
        }

        $pseudo = trim((string) $request->string('username'));

        if ($pseudo === '') {
            throw new ValidationException(['username' => ['Indiquez un pseudo.']]);
        }

        $membre = $this->users->findByUsername($pseudo);

        if ($membre === null) {
            throw new ValidationException(['username' => ['Ce membre est introuvable.']]);
        }

        if ($this->teams->isMember($teamId, $membre->id)) {
            $this->flash('danger', 'Ce membre fait déjà partie de la team.');

            return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
        }

        $this->teams->addMember($teamId, $membre->id);

        $this->flash('success', $membre->username . ' a rejoint la team.');

        return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
    }

    public function removeMember(string $id, string $userId): Response
    {
        $teamId = (int) $id;

        if ($this->findOrFail($teamId) === null) {
            return $this->redirect('/moderation/teams');
        }

        if ($this->teams->memberCount($teamId) <= 1) {
            $this->flash('danger', 'Impossible de retirer le dernier membre : supprimez plutôt la team.');

            return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
        }

        $this->teams->removeMember($teamId, (int) $userId);

        $this->flash('success', 'Membre retiré de la team.');

        return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
    }

    public function setLeader(string $id, string $userId): Response
    {
        $teamId = (int) $id;

        if ($this->findOrFail($teamId) === null) {
            return $this->redirect('/moderation/teams');
        }

        if (!$this->teams->isMember($teamId, (int) $userId)) {
            $this->flash('danger', 'Ce membre ne fait pas partie de la team.');

            return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
        }

        $this->teams->setLeader($teamId, (int) $userId);

        $this->flash('success', 'Nouveau responsable désigné.');

        return $this->redirect('/moderation/teams/' . $teamId . '/modifier');
    }

    /**
     * Le routeur livre les paramètres d'URL en chaîne (Router::match) ; le
     * conteneur les transmet tels quels sous strict_types, d'où le cast ici
     * plutôt qu'un typage `int $id` qui lèverait un TypeError à l'appel.
     */
    public function toggle(string $id): Response
    {
        $teamId = (int) $id;
        $team = $this->teams->find($teamId);

        if ($team === null) {
            $this->flash('danger', 'Cette team n\'existe pas.');

            return $this->redirect('/moderation/teams');
        }

        $this->teams->setPublishDirect($teamId, (int) $team['publish_direct'] !== 1);

        $this->flash('success', (int) $team['publish_direct'] === 1
            ? 'Publication directe désactivée : les uploads de cette team repassent par la validation.'
            : 'Publication directe activée : les uploads de cette team sont mis en ligne sans validation.');

        return $this->redirect('/moderation/teams');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findOrFail(int $teamId): ?array
    {
        $team = $this->teams->find($teamId);

        if ($team === null) {
            $this->flash('danger', 'Cette team n\'existe pas.');
        }

        return $team;
    }

    /**
     * @return array{name: string, description: ?string, color: ?string, animation: ?string}
     */
    private function validated(Request $request): array
    {
        $allowed = implode(',', array_keys(TeamService::ANIMATIONS));

        $data = $this->validate($request, [
            'name' => self::RULES_NAME,
            'description' => self::RULES_DESCRIPTION,
            'color' => self::RULES_COLOR,
            'animation' => 'nullable|in:' . $allowed,
        ], [
            'color.regex' => 'La couleur doit être un code hexadécimal (ex. #58a6ff).',
            'animation.in' => 'Cette animation n\'est pas disponible.',
        ]);

        return [
            'name' => (string) $data['name'],
            'description' => $this->nullable((string) $data['description']),
            'color' => $this->nullable((string) $data['color']),
            'animation' => $this->nullable((string) $data['animation']),
        ];
    }

    /**
     * Membre à qui revient la team créée. Le staff crée souvent pour
     * quelqu'un d'autre : le formulaire lui laisse donc le choix.
     *
     * @throws ValidationException Si le pseudo saisi ne correspond à personne.
     */
    private function responsable(Request $request): int
    {
        if ($request->string('owner') !== 'member') {
            return (int) $this->auth->id();
        }

        $pseudo = trim((string) $request->string('owner_username'));

        if ($pseudo === '') {
            throw new ValidationException([
                'owner_username' => ['Indiquez le pseudo du responsable, ou choisissez « Moi-même ».'],
            ]);
        }

        $membre = $this->users->findByUsername($pseudo);

        if ($membre === null) {
            throw new ValidationException(['owner_username' => ['Ce membre est introuvable.']]);
        }

        return $membre->id;
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
