<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Repositories\WarningRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Avertissements émis par la modération.
 *
 * L'avertissement ne bannit pas (ANTI_ABUSE.md) : il documente un comportement,
 * porte une gravité et peut expirer. Chaque émission et chaque levée laissent
 * une trace dans le journal de modération.
 */
final class WarningService
{
    public function __construct(
        private readonly WarningRepository $warnings,
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly ModerationLogService $log,
        private readonly NotificationService $notifications,
        private readonly Config $config,
    ) {
    }

    /**
     * Données de la page « Avertissements ».
     *
     * @return array{items: array<int, mixed>, page: int, pages: int, total: int, counts: array<string, int>}
     */
    public function overview(string $view, int $page): array
    {
        $view = $view === 'history' ? 'history' : 'active';
        $perPage = max(1, (int) $this->config->get('site.pagination.staff', 25));
        $total = $view === 'history' ? $this->warnings->countHistory() : $this->warnings->countActive();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'view' => $view,
            'items' => $view === 'history'
                ? $this->warnings->history($perPage, ($page - 1) * $perPage)
                : $this->warnings->active($perPage, ($page - 1) * $perPage),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'counts' => [
                'active' => $this->warnings->countActive(),
                'history' => $this->warnings->countHistory(),
            ],
        ];
    }

    /**
     * Émet un avertissement après avoir résolu le membre ciblé.
     *
     * @throws NotFoundException si le membre n'existe pas.
     */
    public function issue(
        int $targetId,
        int $level,
        string $reason,
        int $issuedBy,
        ?string $expiresAt,
    ): void {
        $level = in_array($level, array_keys(WarningRepository::LEVELS), true) ? $level : 1;

        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');

        // On ne peut pas avertir un membre du staff : la sanction appartient à
        // l'administration, pas à la modération (DATABASE.md, hiérarchie).
        if ($this->hasStaffRole($targetId)) {
            throw new ForbiddenException('On n\'avertit pas un membre du staff ici.');
        }

        $warningId = $this->warnings->issue($targetId, $level, $reason, $issuedBy, $expiresAt);

        $this->log->record(
            $issuedBy,
            'warning.issued',
            'user',
            $targetId,
            sprintf('Avertissement (niv. %d) pour %s', $level, $target->username),
        );

        // La personne avertie doit le savoir : la sanction n'a de sens que si
        // elle est connue. La notification est facultative (préférence).
        $this->notifications->notify(
            $targetId,
            'warning',
            sprintf('Un avertissement vous a été adressé (%s).', self::levelLabel($level)),
            '/tableau-de-bord',
            $issuedBy,
            'warning',
            $warningId,
        );
    }

    /**
     * Lève un avertissement.
     */
    public function revoke(int $warningId, int $revokedBy): void
    {
        $warning = $this->warnings->find($warningId) ?? throw new NotFoundException('Avertissement introuvable.');

        if (!$this->warnings->revoke($warningId, $revokedBy)) {
            throw new NotFoundException('Cet avertissement est déjà levé.');
        }

        $this->log->record(
            $revokedBy,
            'warning.revoked',
            'user',
            (int) $warning['user_id'],
            sprintf('Avertissement levé pour %s', (string) $warning['target_name']),
        );
    }

    public static function levelLabel(int $level): string
    {
        return WarningRepository::LEVELS[$level] ?? (string) $level;
    }

    /**
     * Gravités proposées au formulaire, indexées par niveau.
     *
     * @return array<int, string>
     */
    public static function levels(): array
    {
        return WarningRepository::LEVELS;
    }

    /**
     * Identifie un membre par son pseudo, pour le formulaire d'émission.
     *
     * @throws NotFoundException si le pseudo est inconnu.
     */
    public function targetIdByUsername(string $username): int
    {
        $user = $this->users->findByUsername($username);

        if ($user === null) {
            throw new NotFoundException('Membre introuvable.');
        }

        return $user->id;
    }

    /**
     * Un membre du staff (rôle is_staff) ne se fait pas avertir par ses pairs.
     */
    private function hasStaffRole(int $userId): bool
    {
        $user = $this->users->findById($userId);

        if ($user === null) {
            return false;
        }

        $role = $this->roles->find($user->primaryRoleId);

        return $role !== null && (int) $role['is_staff'] === 1;
    }
}
