<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\ModerationLogRepository;

/**
 * Journal des décisions du staff (FEATURES.md — Modération).
 *
 * Chaque action qui engage le site — sanction, validation, annonce,
 * changement de paramètre — y laisse une trace minimale. Les listes servent
 * les pages « Historique » et l'écran d'administration.
 */
final class ModerationLogService
{
    public function __construct(
        private readonly ModerationLogRepository $log,
        private readonly Config $config,
    ) {
    }

    /**
     * Trace une décision.
     *
     * `null` en auteur désigne une décision prise par le site lui-même — une
     * tâche planifiée, par exemple. La colonne accepte déjà l'absence d'auteur
     * depuis qu'un compte supprimé n'emporte plus ses décisions.
     */
    public function record(
        ?int $staffId,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        ?string $detail = null,
    ): void {
        $this->log->record($staffId, $action, $targetType, $targetId, $detail);
    }

    /**
     * Dernières décisions, pour l'accueil du panneau staff.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 10): array
    {
        return $this->log->recent($limit);
    }

    /**
     * Historique paginé, filtrable par auteur, action et cible.
     *
     * @return array{items: array<int, mixed>, page: int, pages: int, total: int,
     *               filters: array<string, mixed>}
     */
    public function history(int $page, ?int $staffId = null, ?string $action = null, ?string $cible = null): array
    {
        [$targetType, $targetId] = $this->parseTarget($cible);

        $perPage = max(1, (int) $this->config->get('site.pagination.staff', 25));
        $total = $this->log->countAll($staffId, $action, $targetType, $targetId);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'items' => $this->log->paginate($perPage, ($page - 1) * $perPage, $staffId, $action, $targetType, $targetId),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'filters' => [
                'staff_id' => $staffId,
                'action' => $action,
                'cible' => $cible,
                'staffs' => $this->log->distinctStaffs(),
                'actions' => $this->log->distinctActions(),
            ],
        ];
    }

    /**
     * Toutes les décisions correspondant aux filtres, pour l'export CSV.
     *
     * @return array<int, array<string, mixed>>
     */
    public function export(?int $staffId = null, ?string $action = null, ?string $cible = null): array
    {
        [$targetType, $targetId] = $this->parseTarget($cible);

        return $this->log->paginate(10000, 0, $staffId, $action, $targetType, $targetId);
    }

    /**
     * Activité agrégée par membre du staff sur une période.
     *
     * @return array<int, array<string, mixed>>
     */
    public function staffActivity(int $days): array
    {
        return $this->log->staffActivity($days);
    }

    /**
     * Traduit une cible d'URL (« user-42 », « torrent-7 ») en type et identifiant.
     *
     * @return array{0: ?string, 1: ?int}
     */
    private function parseTarget(?string $cible): array
    {
        if ($cible === null || $cible === '') {
            return [null, null];
        }

        if (!preg_match('/^([a-z_]+)-(\d+)$/', $cible, $matches)) {
            return [null, null];
        }

        return [$matches[1], (int) $matches[2]];
    }
}
