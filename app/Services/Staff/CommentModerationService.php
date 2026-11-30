<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\TorrentCommentRepository;
use AtlasTorrent\Services\ReportService;

/**
 * Relecture des commentaires de torrents par le staff.
 *
 * Les commentaires étaient le seul contenu du site qu'aucun écran ne
 * permettait de relire d'ensemble : on pouvait les signaler un par un, mais
 * pas les parcourir. Une série de messages déposés à la chaîne — la forme la
 * plus courante d'abus — restait donc invisible tant que personne ne la
 * signalait torrent par torrent.
 *
 * Le service ne juge pas : il liste et il supprime. La décision reste au
 * membre du staff, et chaque suppression laisse une trace au journal.
 */
final class CommentModerationService
{
    public function __construct(
        private readonly TorrentCommentRepository $comments,
        private readonly ModerationLogService $log,
        private readonly ReportService $reports,
        private readonly Config $config,
    ) {
    }

    /**
     * File de relecture, la plus récente en tête.
     *
     * @return array{items: array<int, array<string, mixed>>, page: int, pages: int, total: int, search: string}
     */
    public function queue(string $search, int $page): array
    {
        $perPage = max(1, (int) $this->config->get('site.pagination.comments', 30));
        $total = $this->comments->countForStaff($search);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'items' => $this->comments->paginateForStaff($search, $perPage, ($page - 1) * $perPage),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'search' => $search,
        ];
    }

    /**
     * Supprime une sélection de commentaires.
     *
     * Traiter en lot est le point de cet écran : sanctionner dix messages
     * déposés à la chaîne un par un demande dix confirmations, et personne ne
     * le fait jusqu'au bout.
     *
     * @param array<int, int> $ids
     *
     * @return int Nombre de commentaires supprimés.
     */
    public function delete(array $ids, int $staffId): int
    {
        $supprimes = 0;

        foreach ($ids as $id) {
            $id = (int) $id;

            if ($id <= 0 || $this->comments->deleteWithReplies($id) === 0) {
                continue;
            }

            // Un signalement dont l'objet n'existe plus resterait ouvert pour
            // toujours dans la file, sans rien à examiner.
            $this->reports->closeForDeletedSubject('torrent_comment', $id);

            ++$supprimes;
        }

        if ($supprimes > 0) {
            $this->log->record(
                $staffId,
                'comment.deleted',
                'torrent_comment',
                null,
                sprintf('%d commentaire(s) supprimé(s)', $supprimes),
            );
        }

        return $supprimes;
    }
}
