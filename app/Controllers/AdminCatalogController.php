<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Staff\AdminAttributeService;
use AtlasTorrent\Services\Staff\AdminBadgeService;
use AtlasTorrent\Services\Staff\AdminCatalogService;

/**
 * Gestion du catalogue par l'administration.
 *
 * Trois sections : catégories, attributs (groupes et valeurs), badges.
 * Les mutations sont tracées dans le journal de modération ; les suppressions
 * qui emporteraient des torrents ou des attributions sont refusées par le
 * service.
 */
final class AdminCatalogController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly AdminCatalogService $catalog,
        private readonly AdminAttributeService $catalogAttributes,
        private readonly AdminBadgeService $catalogBadges,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('admin.catalog.index', [
            'title' => 'Catalogue',
            'active' => 'admin-catalog',
        ]);
    }

    // ------------------------------------------------------------------
    // Catégories
    // ------------------------------------------------------------------

    public function categories(Request $request): Response
    {
        $categories = $this->catalog->categories();
        $editionId = $request->integer('modifier');

        return $this->render('admin.catalog.categories', [
            'title' => 'Catégories',
            'active' => 'admin-catalog',
            'categories' => $categories,
            'parents' => $this->catalog->categoryOptions($editionId ?? 0),
            'edition' => $editionId === null ? null : $this->catalog->category($editionId),
        ]);
    }

    public function createCategory(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:120',
        ]);

        try {
            $this->catalog->createCategory($data, (int) $this->auth->id());
        } catch (ForbiddenException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/categories');
        }

        $this->flash('success', 'Catégorie créée.');

        return $this->back($request, '/administration/catalogue/categories');
    }

    public function updateCategory(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:120',
        ]);

        try {
            $this->catalog->updateCategory((int) $request->route('id'), $data, (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/categories');
        }

        $this->flash('success', 'Catégorie mise à jour.');

        return $this->back($request, '/administration/catalogue/categories');
    }

    public function deleteCategory(Request $request): Response
    {
        try {
            $this->catalog->deleteCategory((int) $request->route('id'), (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/categories');
        }

        $this->flash('success', 'Catégorie supprimée.');

        return $this->back($request, '/administration/catalogue/categories');
    }

    // ------------------------------------------------------------------
    // Attributs
    // ------------------------------------------------------------------

    public function attributes(Request $request): Response
    {
        $categories = $this->catalog->categories();
        $categoryId = $request->integer('categorie');

        if ($categoryId === null && $categories !== []) {
            $categoryId = (int) $categories[0]['id'];
        }

        if ($categoryId === null || !in_array($categoryId, array_column($categories, 'id'), true)) {
            return $this->render('admin.catalog.attributes', [
                'title' => 'Attributs',
                'active' => 'admin-catalog',
                'categories' => $categories,
                'category_id' => 0,
                'groups' => [],
                'editionGroup' => null,
                'editionValue' => null,
            ]);
        }

        $editionGroup = $request->integer('groupe');
        $editionValue = $request->integer('valeur');

        return $this->render('admin.catalog.attributes', [
            'title' => 'Attributs',
            'active' => 'admin-catalog',
            'categories' => $categories,
            'category_id' => $categoryId,
            'groups' => $this->catalogAttributes->groups($categoryId),
            'editionGroup' => $editionGroup === null ? null : $this->groupOrNull($editionGroup, $categoryId),
            'editionValue' => $editionValue === null ? null : $this->valueOrNull($editionValue),
        ]);
    }

    public function createGroup(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:80',
            'categorie' => 'required|integer',
        ]);

        try {
            $this->catalogAttributes->createGroup((int) $data['categorie'], $data, (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/attributs');
        }

        $this->flash('success', 'Groupe d\'attributs créé.');

        return $this->redirect('/administration/catalogue/attributs?categorie=' . (int) $data['categorie']);
    }

    public function updateGroup(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:80',
            'categorie' => 'required|integer',
        ]);

        try {
            $this->catalogAttributes->updateGroup((int) $request->route('id'), $data, (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/attributs');
        }

        $this->flash('success', 'Groupe mis à jour.');

        return $this->redirect('/administration/catalogue/attributs?categorie=' . (int) $data['categorie']);
    }

    public function deleteGroup(Request $request): Response
    {
        try {
            $this->catalogAttributes->deleteGroup((int) $request->route('id'), (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/attributs');
        }

        $this->flash('success', 'Groupe supprimé.');

        return $this->back($request, '/administration/catalogue/attributs');
    }

    public function createValue(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:80',
            'groupe' => 'required|integer',
            'categorie' => 'required|integer',
        ]);

        try {
            $this->catalogAttributes->createValue((int) $data['groupe'], $data, (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/attributs');
        }

        $this->flash('success', 'Valeur ajoutée.');

        return $this->redirect('/administration/catalogue/attributs?categorie=' . (int) $data['categorie']);
    }

    public function updateValue(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:80',
            'categorie' => 'required|integer',
        ]);

        try {
            $this->catalogAttributes->updateValue((int) $request->route('id'), $data, (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/attributs');
        }

        $this->flash('success', 'Valeur mise à jour.');

        return $this->redirect('/administration/catalogue/attributs?categorie=' . (int) $data['categorie']);
    }

    public function deleteValue(Request $request): Response
    {
        try {
            $this->catalogAttributes->deleteValue((int) $request->route('id'), (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/attributs');
        }

        $this->flash('success', 'Valeur supprimée.');

        return $this->back($request, '/administration/catalogue/attributs');
    }

    // ------------------------------------------------------------------
    // Badges
    // ------------------------------------------------------------------

    public function badges(Request $request): Response
    {
        $editionId = $request->integer('modifier');

        return $this->render('admin.catalog.badges', [
            'title' => 'Badges',
            'active' => 'admin-catalog',
            'badges' => $this->catalogBadges->badges(),
            'rules' => AdminBadgeService::BADGE_RULES,
            'ruleLabels' => AdminBadgeService::BADGE_RULE_LABELS,
            'edition' => $editionId === null ? null : $this->catalogBadges->badge($editionId),
        ]);
    }

    public function createBadge(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:80',
            'description' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:30',
            'color' => 'nullable|string|max:7',
            'threshold' => 'nullable|integer',
            'reward_points' => 'nullable|integer',
        ]);

        try {
            $this->catalogBadges->createBadge($data, (int) $this->auth->id());
        } catch (ForbiddenException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/badges');
        }

        $this->flash('success', 'Badge créé.');

        return $this->back($request, '/administration/catalogue/badges');
    }

    public function updateBadge(Request $request): Response
    {
        $data = $this->validate($request, [
            'name' => 'required|string|max:80',
            'description' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:30',
            'color' => 'nullable|string|max:7',
            'threshold' => 'nullable|integer',
            'reward_points' => 'nullable|integer',
        ]);

        try {
            $this->catalogBadges->updateBadge((int) $request->route('id'), $data, (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/badges');
        }

        $this->flash('success', 'Badge mis à jour.');

        return $this->back($request, '/administration/catalogue/badges');
    }

    public function deleteBadge(Request $request): Response
    {
        try {
            $this->catalogBadges->deleteBadge((int) $request->route('id'), (int) $this->auth->id());
        } catch (ForbiddenException|NotFoundException $refus) {
            $this->flash('error', $refus->getMessage());

            return $this->back($request, '/administration/catalogue/badges');
        }

        $this->flash('success', 'Badge supprimé.');

        return $this->back($request, '/administration/catalogue/badges');
    }

    // ------------------------------------------------------------------

    /**
     * Groupe d'édition, uniquement s'il appartient à la catégorie affichée.
     *
     * @return array<string, mixed>|null
     */
    private function groupOrNull(int $groupId, int $categoryId): ?array
    {
        $group = $this->catalogAttributes->groups($categoryId);

        foreach ($group as $candidate) {
            if ((int) $candidate['id'] === $groupId) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Valeur d'édition, uniquement si elle existe.
     *
     * @return array<string, mixed>|null
     */
    private function valueOrNull(int $valueId): ?array
    {
        try {
            return $this->catalogAttributes->value($valueId);
        } catch (NotFoundException) {
            return null;
        }
    }
}
