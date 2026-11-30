<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\TorrentCategoryRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Community\ContentRequestService;
use AtlasTorrent\Services\PermissionService;

/**
 * Demandes de contenu : liste, formulaire, remplissage et annulation.
 */
final class ContentRequestController extends Controller
{
    private const RULES_TITLE = 'required|string|min:3|max:255';
    private const RULES_DESCRIPTION = 'nullable|string|max:5000';
    private const RULES_CATEGORY = 'nullable|integer';
    private const RULES_YEAR = 'nullable|integer';
    private const RULES_REFERENCE_URL = 'nullable|url|max:500';

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly ContentRequestService $requests,
        private readonly TorrentCategoryRepository $categories,
        private readonly PermissionService $permissions,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $page = max(1, $request->integer('page', 1) ?? 1);

        return $this->render('requests.index', [
            'title' => 'Demandes de contenu',
            'active' => 'requests',
            'pagination' => $this->requests->paginated($page, 20),
            'currentUserId' => (int) $this->auth->id(),
            'canFill' => $this->permissions->has((int) $this->auth->id(), 'torrent.validate'),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->render('requests.create', [
            'title' => 'Nouvelle demande',
            'active' => 'requests',
            'categories' => $this->categories->parentsFor(),
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request, [
            'title' => self::RULES_TITLE,
            'year' => self::RULES_YEAR,
            'reference_url' => self::RULES_REFERENCE_URL,
            'description' => self::RULES_DESCRIPTION,
            'category_id' => self::RULES_CATEGORY,
        ]);

        $year = null;

        if (isset($data['year']) && $data['year'] !== '' && $data['year'] !== null) {
            $year = (int) $data['year'];

            if ($year < 1888 || $year > 2100) {
                $year = null;
            }
        }

        $referenceUrl = isset($data['reference_url']) && $data['reference_url'] !== '' ? (string) $data['reference_url'] : null;
        $description = isset($data['description']) && $data['description'] !== '' ? (string) $data['description'] : null;
        $categoryId = isset($data['category_id']) && $data['category_id'] !== '' ? (int) $data['category_id'] : null;

        $this->requests->create(
            (int) $this->auth->id(),
            (string) $data['title'],
            $description,
            $categoryId,
            $year,
            $referenceUrl,
        );

        $this->flash('success', 'Demande publiée.');

        return $this->redirect('/demandes');
    }

    public function fill(Request $request): Response
    {
        $requestId = (int) $request->route('id');

        if ($this->requests->find($requestId) === null) {
            throw new NotFoundException();
        }

        $this->requests->fill($requestId, null);

        $this->flash('success', 'Demande marquée comme remplie.');

        return $this->back($request, '/demandes');
    }

    public function cancel(Request $request): Response
    {
        $requestId = (int) $request->route('id');

        if (!$this->requests->cancel($requestId, (int) $this->auth->id())) {
            throw new NotFoundException();
        }

        $this->flash('success', 'Demande retirée.');

        return $this->back($request, '/demandes');
    }
}
