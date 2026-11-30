<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\ReportRepository;
use AtlasTorrent\Repositories\SupportRequestRepository;
use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\MaintenanceService;
use AtlasTorrent\Services\Staff\Console\OwnerConsoleGate;
use AtlasTorrent\Middleware\RequirePermission;

/**
 * Page d'accueil de l'administration.
 *
 * Regroupe les modules : utilisateurs, annonces, paramètres, maintenance.
 * Chaque module n'est affiché qu'avec sa permission.
 */
final class AdminController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly PermissionService $permissions,
        private readonly MaintenanceService $maintenance,
        private readonly TorrentPublishRepository $publications,
        private readonly ReportRepository $reports,
        private readonly SupportRequestRepository $support,
        private readonly OwnerConsoleGate $console,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $userId = (int) $this->auth->id();
        $can = fn (string $permission): bool => $this->permissions->has($userId, $permission);

        $modules = [];

        if ($can('admin.access')) {
            $modules[] = [
                'id' => 'admin-users',
                'url' => '/administration/utilisateurs',
                'label' => 'Utilisateurs',
                'icon' => 'users',
                'description' => 'Rechercher, restreindre, changer un rôle.',
            ];
        }

        if ($can('torrent.validate')) {
            $modules[] = [
                'id' => 'admin-torrents',
                'url' => '/administration/torrents',
                'label' => 'Torrents',
                'icon' => 'torrent',
                'description' => 'Chercher, modifier, retirer, marquer freeleech.',
            ];
        }

        if ($can('admin.announcements')) {
            $modules[] = [
                'id' => 'announcements',
                'url' => '/administration/annonces',
                'label' => 'Actualités',
                'icon' => 'megaphone',
                'description' => 'Publier une news : chaque membre est notifié, le clic mène au post.',
            ];
        }

        if ($can('admin.settings')) {
            $modules[] = [
                'id' => 'admin-settings',
                'url' => '/administration/parametres',
                'label' => 'Paramètres',
                'icon' => 'settings',
                'description' => 'Modifier la configuration du site à chaud.',
            ];
            $modules[] = [
                'id' => 'admin-donation',
                'url' => '/administration/donation',
                'label' => 'Donation',
                'icon' => 'gift',
                'description' => 'Moyens de don proposés aux membres : PayPal, virement, crypto.',
            ];
        }

        if ($can('admin.roles')) {
            $modules[] = [
                'id' => 'admin-roles',
                'url' => '/administration/roles',
                'label' => 'Rôles et permissions',
                'icon' => 'crown',
                'description' => 'Qui peut faire quoi, d’un coup d’œil.',
            ];
        }

        if ($can('admin.statistics')) {
            $modules[] = [
                'id' => 'admin-statistics',
                'url' => '/administration/statistiques',
                'label' => 'Statistiques',
                'icon' => 'trophy',
                'description' => 'Chiffres du site : membres, catalogue, tracker.',
            ];
            $modules[] = [
                'id' => 'admin-diagnostic',
                'url' => '/administration/diagnostic',
                'label' => 'Diagnostic d\'essaim',
                'icon' => 'torrent',
                'description' => 'Ce que le tracker voit d\'un torrent, sans identité.',
            ];
        }

        if ($can('admin.catalog')) {
            $modules[] = [
                'id' => 'admin-catalog',
                'url' => '/administration/catalogue',
                'label' => 'Catalogue',
                'icon' => 'view-cards',
                'description' => 'Catégories, attributs, badges : ce que le site propose.',
            ];
        }

        if ($can('admin.maintenance')) {
            $modules[] = [
                'id' => 'admin-maintenance',
                'url' => '/administration/maintenance',
                'label' => 'Maintenance',
                'icon' => 'wrench',
                'description' => 'Mode maintenance, cache, compteurs.',
                'badge' => $this->maintenance->isMaintenance() ? 'Actif' : null,
            ];
        }

        // Même règle que RequireOwnerConsole : la tuile n'apparaît qu'au
        // propriétaire, et seulement si la console est allumée dans le .env.
        if ($can('admin.maintenance') && $this->console->allows($this->auth->user())) {
            $modules[] = [
                'id' => 'admin-console',
                'url' => '/administration/console',
                'label' => 'Console',
                'icon' => 'wrench',
                'description' => 'Terminal et MySQL, réservés au propriétaire.',
                'badge' => null,
            ];
        }

        // Le tableau de bord n'a pas de permission propre : il vaut par ce
        // qu'il donne à voir. Sans aucune tuile, il n'y a rien à montrer — et
        // le laisser s'ouvrir laissait un membre ordinaire atteindre l'écran
        // par son URL, alors que le menu le lui cachait.
        if ($modules === []) {
            throw new ForbiddenException();
        }

        $verifiedAt = $this->session->get('2fa_verified_at');

        return $this->render('admin.index', [
            'title' => 'Administration',
            'active' => 'admin',
            'modules' => $modules,
            'maintenance' => $this->maintenance->isMaintenance(),
            'alertes' => $this->alertes($can),
            // La re-vérification du code secret protège l'usage des droits
            // élevés : tant qu'elle n'est pas fraîche, chaque module y mènera.
            // Un bandeau le dit d'avance, plutôt que de surprendre au clic.
            'two_factor_fresh' => is_int($verifiedAt)
                && $verifiedAt > time() - RequirePermission::TWO_FACTOR_TTL_SECONDS,
        ]);
    }

    /**
     * Ce qui attend une décision, en chiffres.
     *
     * L'écran n'était qu'un menu : il fallait ouvrir chaque module pour
     * découvrir qu'il n'y avait rien à y faire — ou l'inverse. Les compteurs
     * existaient déjà, ils n'étaient rassemblés nulle part.
     *
     * Chaque ligne est filtrée par la permission qui ouvre l'écran concerné :
     * annoncer un chiffre qu'on ne peut pas aller traiter n'aide personne.
     *
     * @param callable(string): bool $can
     *
     * @return list<array{label: string, value: int, url: string, tone: string}>
     */
    private function alertes(callable $can): array
    {
        $alertes = [];

        if ($can('torrent.validate')) {
            $enAttente = $this->publications->countPending();

            $alertes[] = [
                'label' => 'Torrents à relire',
                'value' => $enAttente,
                'url' => '/moderation/torrents',
                'tone' => $enAttente > 0 ? 'warning' : 'success',
            ];
        }

        if ($can('moderation.view_reports')) {
            $signalements = $this->reports->openCount();

            $alertes[] = [
                'label' => 'Signalements ouverts',
                'value' => $signalements,
                'url' => '/moderation/signalements',
                'tone' => $signalements > 0 ? 'danger' : 'success',
            ];

            $demandes = $this->support->openCount();

            $alertes[] = [
                'label' => 'Demandes au staff',
                'value' => $demandes,
                'url' => '/moderation/demandes',
                'tone' => $demandes > 0 ? 'warning' : 'success',
            ];
        }

        return $alertes;
    }
}
