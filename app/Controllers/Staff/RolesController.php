<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\PermissionRepository;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Matrice des rôles et permissions.
 *
 * La matrice répond d'un coup d'œil à « qui peut faire quoi ? » — question
 * qui, faute de réponse visible, se traite d'ordinaire en lisant du PHP.
 *
 * Elle est modifiable, rôle par rôle. Le seeder reste la référence tant qu'un
 * rôle n'a pas été touché ici ; dès qu'il l'est, il devient sien et le seeder
 * ne le retouche plus. Sans cette bascule, l'écran aurait menti : la décision
 * prise à l'écran aurait été effacée au prochain `--seed`.
 */
final class RolesController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly RoleRepository $roles,
        private readonly PermissionRepository $permissionsRepository,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly ModerationLogService $log,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('admin.roles', [
            'title' => 'Rôles et permissions',
            'active' => 'admin-roles',
            'roles' => $this->roles->allForMatrix(),
            'parModule' => $this->permissionsRepository->groupedByModule(),
            'accordees' => $this->permissionsRepository->matrix(),
        ]);
    }

    public function create(): Response
    {
        return $this->render('admin.roles-create', [
            'title' => 'Créer un rôle',
            'active' => 'admin-roles',
        ]);
    }

    public function store(Request $request): Response
    {
        $name = trim((string) $request->input('name', ''));
        $displayName = trim((string) $request->input('display_name', ''));
        $description = trim((string) $request->input('description', ''));
        $color = trim((string) $request->input('color', '#8b949e'));
        $priority = max(0, min(65535, (int) $request->input('priority', 0)));
        $level = max(0, min(255, (int) $request->input('level', 0)));
        $isStaff = (bool) $request->input('is_staff', false);

        if (!preg_match('/^[a-z][a-z0-9_]{1,48}[a-z0-9]$/', $name)) {
            $this->flash('error', 'Le nom technique doit être en minuscules, sans accent, 3–50 caractères (lettres, chiffres, _).');
            return $this->redirect('/administration/roles/creer');
        }

        if ($displayName === '' || mb_strlen($displayName) > 80) {
            $this->flash('error', 'Le nom affiché est obligatoire (80 caractères maximum).');
            return $this->redirect('/administration/roles/creer');
        }

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#8b949e';
        }

        if ($this->roles->findByName($name) !== null) {
            $this->flash('error', 'Un rôle avec ce nom technique existe déjà.');
            return $this->redirect('/administration/roles/creer');
        }

        $roleId = $this->roles->create($name, $displayName, $description, $color, $priority, $level, $isStaff);

        $this->log->record(
            (int) $this->auth->id(),
            'role.created',
            'role',
            $roleId,
            sprintf('Nouveau rôle "%s" (%s)', $displayName, $name),
        );

        $this->flash('success', 'Rôle créé. Définissez maintenant ses permissions.');

        return $this->redirect('/administration/roles/' . $name . '/modifier');
    }

    /**
     * Réglage d'un rôle, permission par permission.
     *
     * Un rôle à la fois : la matrice complète fait 20 × 38 cases, et un
     * formulaire de sept cent soixante cases ne se relit pas avant d'être
     * envoyé.
     */
    public function edit(Request $request): Response
    {
        $role = $this->role((string) $request->route('name'));

        return $this->render('admin.roles-edit', [
            'title' => 'Permissions de ' . (string) $role['display_name'],
            'active' => 'admin-roles',
            'role' => $role,
            'parModule' => $this->permissionsRepository->groupedByModule(),
            'accordees' => array_flip($this->permissionsRepository->namesForRoleId((int) $role['id'])),
        ]);
    }

    /**
     * Enregistre les permissions d'un rôle.
     */
    public function update(Request $request): Response
    {
        $role = $this->role((string) $request->route('name'));
        $roleId = (int) $role['id'];

        $choisies = $request->input('permissions', []);
        $choisies = is_array($choisies) ? array_map('strval', array_keys($choisies)) : [];

        $this->permissionsRepository->replaceForRole($roleId, $choisies);

        // Le rôle devient sien : le seeder ne le retouchera plus.
        $this->roles->setCustomised($roleId, true);

        // Les permissions sont mises en cache par compte : la matrice change
        // pour tout un rôle, il faut tout relâcher.
        $this->permissions->forgetAll();

        $this->log->record(
            (int) $this->auth->id(),
            'role.permissions_changed',
            'role',
            $roleId,
            sprintf('%s : %d permission(s)', (string) $role['display_name'], count($choisies)),
        );

        $this->flash('success', 'Permissions enregistrées. Ce rôle ne suit plus le code.');

        return $this->redirect('/administration/roles');
    }

    /**
     * Rend un rôle au code qu'il déclare.
     */
    public function reset(Request $request): Response
    {
        $role = $this->role((string) $request->route('name'));

        $this->roles->setCustomised((int) $role['id'], false);

        $this->log->record(
            (int) $this->auth->id(),
            'role.permissions_reset',
            'role',
            (int) $role['id'],
            sprintf('%s revient à la matrice du code', (string) $role['display_name']),
        );

        $this->flash(
            'success',
            'Ce rôle suivra de nouveau le code au prochain déploiement des permissions.',
        );

        return $this->redirect('/administration/roles');
    }

    /**
     * @return array<string, mixed>
     */
    private function role(string $name): array
    {
        return $this->roles->findByName($name)
            ?? throw new NotFoundException('Rôle introuvable.');
    }
}
