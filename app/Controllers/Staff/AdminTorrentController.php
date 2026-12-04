<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\TorrentPublishRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\ModerationLogService;
use AtlasTorrent\Services\Staff\AdminTorrentStats;
use AtlasTorrent\Services\TrackerSyncService;

/**
 * Administration du catalogue : chercher et agir sur n'importe quel torrent.
 *
 * La file de validation ne traite que les nouvelles publications. Passé ce
 * cap, un torrent en ligne n'était plus atteignable depuis l'administration :
 * corriger une catégorie ou retirer un contenu demandait du SQL.
 *
 * Les trois statuts sont visibles — en ligne, en attente, retiré. Un torrent
 * refusé par erreur doit pouvoir être retrouvé.
 */
final class AdminTorrentController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly TorrentRepository $torrents,
        private readonly TorrentPublishRepository $publications,
        private readonly PermissionService $permissions,
        private readonly ModerationLogService $log,
        private readonly TrackerSyncService $tracker,
        private readonly AdminTorrentStats $stats,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('q'));
        $status = (string) $request->string('statut');
        $page = max(1, (int) $request->query('page', 1));
        $total = $this->torrents->adminCount($search, $status);

        return $this->render('admin.torrents.index', [
            'title' => 'Torrents',
            'active' => 'admin-torrents',
            'items' => $this->stats->hydrate($this->torrents->adminList(
                $search, $status, self::PER_PAGE, ($page - 1) * self::PER_PAGE,
            )),
            'search' => $search,
            'statut' => $status,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE)),
            'total' => $total,
            'peutFreeleech' => $this->permissions->has((int) $this->auth->id(), 'torrent.freeleech'),
        ]);
    }

    /**
     * Pose ou lève le freeleech d'un torrent.
     *
     * Le marquage n'existait qu'à la publication : la permission
     * `torrent.freeleech` était accordée sans qu'aucun écran ne s'en serve.
     */
    public function toggleFreeleech(Request $request): Response
    {
        $staffId = (int) $this->auth->id();

        if (!$this->permissions->has($staffId, 'torrent.freeleech')) {
            throw new ForbiddenException('Vous ne pouvez pas modifier le freeleech.');
        }

        $id = (int) $request->route('id');
        // Tous statuts : un torrent retiré doit rester administrable.
        $torrent = $this->publications->find($id) ?? throw new NotFoundException('Torrent introuvable.');

        $actif = (int) ($torrent['is_freeleech'] ?? 0) === 1;
        $this->torrents->setFreeleech($id, !$actif);

        // Le tracker décide seul à chaque annonce : sans cette poussée, le
        // marquage serait posé sur le site et sans effet sur les ratios.
        $this->tracker->registerTorrent(
            (string) $torrent['info_hash'],
            $id,
            !$actif,
            (int) ($torrent['is_public'] ?? 0) === 1,
        );

        $this->log->record(
            $staffId,
            $actif ? 'torrent.freeleech_off' : 'torrent.freeleech_on',
            'torrent',
            $id,
            sprintf('« %s »', (string) $torrent['title']),
        );

        $this->flash('success', $actif ? 'Freeleech retiré.' : 'Freeleech posé.');

        return $this->back($request, '/administration/torrents');
    }
}
