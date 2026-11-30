<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\PermissionRepository;
use AtlasTorrent\Repositories\ReportRepository;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Signalements : dépôt par les membres, traitement par le staff.
 *
 * Le signalement ne juge pas : il alerte. La décision appartient au staff, et
 * la trace du traitement est conservée — qui a tranché, quand, et comment.
 */
final class ReportService
{
    /** Objets signalables. */
    public const SUBJECTS = ['forum_post', 'forum_topic', 'message', 'user', 'torrent_comment'];

    /**
     * Motifs proposés.
     *
     * Une liste fermée plutôt qu'un texte libre : elle permet de trier la file
     * et évite au signaleur de rédiger. Le champ libre reste disponible pour
     * préciser.
     */
    public const REASONS = [
        'spam' => 'Spam ou publicité',
        'abuse' => 'Propos agressifs ou harcèlement',
        'illegal' => 'Contenu illégal',
        'offtopic' => 'Hors sujet',
        'other' => 'Autre',
    ];

    public function __construct(
        private readonly ReportRepository $reports,
        private readonly ModerationLogService $log,
        private readonly Config $config,
        private readonly NotificationService $notifier,
        private readonly PermissionRepository $permissions,
    ) {
    }

    /**
     * Dépose un signalement.
     *
     * @return string Message de confirmation destiné au signaleur.
     */
    public function report(
        int $reporterId,
        string $subjectType,
        int $subjectId,
        string $reason,
        ?string $details,
    ): string {
        if (!in_array($subjectType, self::SUBJECTS, true)) {
            throw new ForbiddenException('Ce contenu ne peut pas être signalé.');
        }

        if (!isset(self::REASONS[$reason])) {
            throw new ForbiddenException('Motif de signalement inconnu.');
        }

        // Se signaler soi-même n'a pas de sens et encombrerait la file.
        if ($subjectType === 'user' && $subjectId === $reporterId) {
            throw new ForbiddenException('Vous ne pouvez pas vous signaler vous-même.');
        }

        $details = $details === null ? null : mb_substr(trim($details), 0, 1000);

        if (!$this->reports->open($reporterId, $subjectType, $subjectId, $reason, $details ?: null)) {
            return 'Vous avez déjà signalé ce contenu. Le staff en a été informé.';
        }

        $this->notifyStaff($reporterId);

        return 'Signalement transmis au staff. Merci.';
    }

    /**
     * Alerte le staff qu'un signalement vient d'arriver.
     *
     * Destinataires : tous les comptes détenant `moderation.view_reports`,
     * Propriétaire compris — les refus individuels restent respectés. Le
     * signaleur lui-même est écarté par `notify()` (personne ne se notifie
     * soi-même). La notification est volontairement dépourvue de préférence
     * de désactivation : elle protège la file, elle ne la meuble pas.
     */
    private function notifyStaff(int $reporterId): void
    {
        $url = '/moderation/signalements';

        foreach ($this->permissions->userIdsWith('moderation.view_reports') as $staffId) {
            $this->notifier->notify(
                $staffId,
                'report.submitted',
                'Nouveau signalement à traiter',
                $url,
                $reporterId,
            );
        }
    }

    /**
     * File d'attente du staff.
     *
     * @return array{items: array<int, mixed>, page: int, pages: int, total: int, counts: array<string, int>}
     */
    public function queue(string $status, int $page): array
    {
        $status = in_array($status, ['open', 'handled', 'rejected'], true) ? $status : 'open';
        $perPage = max(1, (int) $this->config->get('site.pagination.reports', 25));
        $total = $this->reports->countByStatus($status);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'status' => $status,
            'items' => $this->reports->paginate($status, $perPage, ($page - 1) * $perPage),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'counts' => [
                'open' => $this->reports->countByStatus('open'),
                'handled' => $this->reports->countByStatus('handled'),
                'rejected' => $this->reports->countByStatus('rejected'),
            ],
        ];
    }

    /** Nombre de signalements en attente, pour la pastille du staff. */
    public function openCount(): int
    {
        return $this->reports->openCount();
    }

    /**
     * Signalements en attente depuis plus de 48 heures.
     *
     * Le traitement d'un signalement est un geste simple : en laisser traîner
     * revient à dire au membre que son appel n'a servi à rien. Ce compteur
     * alimente l'alerte du tableau de bord de la modération.
     */
    public function openStaleCount(int $hours = 48): int
    {
        return $this->reports->openOlderThan($hours);
    }

    /**
     * Détail d'un signalement, pour la page du staff.
     *
     * @return array<string, mixed>
     */
    public function detail(int $reportId): array
    {
        return $this->reports->find($reportId) ?? throw new NotFoundException('Signalement introuvable.');
    }

    /**
     * Clôt un signalement, en le retenant ou en l'écartant.
     */
    public function close(int $reportId, int $handlerId, bool $accepted, ?string $resolution): void
    {
        $this->reports->close(
            $reportId,
            $handlerId,
            $accepted ? 'handled' : 'rejected',
            $resolution === null ? null : mb_substr(trim($resolution), 0, 255),
        );

        $this->log->record(
            $handlerId,
            $accepted ? 'report.handled' : 'report.rejected',
            'report',
            $reportId,
            $resolution === null || trim($resolution) === ''
                ? ($accepted ? 'Signalement retenu' : 'Signalement écarté')
                : mb_substr(trim($resolution), 0, 200),
        );
    }

    /**
     * Clôt les signalements dont l'objet a disparu.
     */
    public function closeForDeletedSubject(string $subjectType, int $subjectId): void
    {
        $this->reports->closeForSubject($subjectType, $subjectId, 'Contenu supprimé.');
    }

}
