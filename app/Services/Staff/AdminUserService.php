<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\TrackerSyncService;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\HitAndRunRepository;
use AtlasTorrent\Repositories\ModuleBanRepository;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\UserNoteRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Repositories\UserRestrictionRepository;
use AtlasTorrent\Repositories\WarningRepository;
use AtlasTorrent\Services\PermissionService;

/**
 * Gestion des membres par l'administration (FEATURES.md — Administration).
 *
 * Un membre se sanctionne par un niveau de restriction (ANTI_ABUSE.md : aucun
 * bannissement). Chaque changement de niveau ou de
 * rôle est tracé et invalide le cache de permissions du membre concerné.
 */
final class AdminUserService
{
    /** À partir de ce niveau, le téléchargement est coupé (User::canDownload). */
    private const NIVEAU_SANS_TELECHARGEMENT = 3;

    /**
     * Libellés des niveaux de restriction (ANTI_ABUSE.md).
     */
    public const RESTRICTION_LEVELS = [
        0 => 'Compte normal',
        1 => 'Surveillance',
        2 => 'Restrictions légères',
        3 => 'Restriction téléchargement',
        4 => 'Compte communautaire limité',
        5 => 'Compte observation',
    ];

    /**
     * Ce que chaque niveau change réellement pour le membre, tel que le code
     * l'applique (User::isRestricted(), User::canDownload()).
     */
    public const RESTRICTION_DETAILS = [
        0 => 'Accès complet.',
        1 => 'Le compte est suivi par le staff et son score de confiance baisse. Plus de points bonus pour le seed, plus de mini-jeux, plus de promotion automatique de rang, et le membre n\'apparaît plus dans les classements. Le téléchargement reste possible.',
        2 => 'Les mêmes limites que la surveillance (plus de points bonus de seed, de mini-jeux, de promotion automatique ni de classement), avec une baisse plus forte du score de confiance. Le téléchargement reste possible.',
        3 => 'Téléchargement bloqué sur le site comme sur le tracker, en plus des limites des niveaux précédents. Le forum et les messages restent accessibles.',
        4 => 'Téléchargement bloqué et toutes les limites précédentes, avec un score de confiance encore réduit.',
        5 => 'Téléchargement bloqué et toutes les limites précédentes. Dernier palier avant décision du staff.',
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly WarningRepository $warnings,
        private readonly UserNoteRepository $userNotes,
        private readonly ModerationLogService $log,
        private readonly PermissionService $permissions,
        private readonly Config $config,
        private readonly TrackerSyncService $tracker,
        private readonly NotificationService $notifications,
        private readonly ModuleBanRepository $bans,
        // Ajoutés ensuite, toujours en fin de constructeur : l'autowiring les
        // fournit en production, les jeux de tests positionnels restent faciles
        // à compléter d'un argument.
        private readonly HitAndRunRepository $hitAndRuns,
        private readonly TrustScoreService $trust,
        private readonly UserRestrictionRepository $restrictions,
    ) {
    }

    /**
     * Liste des membres, filtrée par pseudo et par état.
     *
     * `never_active` isole les comptes n'ayant jamais partagé un octet
     * (Zero Log : aucun historique de visite n'existe, les compteurs de
     * partage sont la seule preuve d'activité).
     *
     * @return array{items: array<int, mixed>, page: int, pages: int, total: int, query: string, etat: string}
     */
    public function list(string $query, int $page, string $etat = ''): array
    {
        $query = mb_substr(trim($query), 0, 50);
        $perPage = max(1, (int) $this->config->get('site.pagination.users', 50));
        $neverActive = $etat === 'never_active';

        if ($neverActive) {
            $total = $this->users->countNeverActive();
            $pages = max(1, (int) ceil($total / $perPage));
            $page = max(1, min($page, $pages));

            return [
                'items' => $this->users->neverActivePaged($perPage, ($page - 1) * $perPage),
                'page' => $page,
                'pages' => $pages,
                'total' => $total,
                'query' => '',
                'etat' => 'never_active',
            ];
        }

        $total = $query === '' ? $this->users->count() : $this->users->countSearch($query);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'items' => $query === ''
                ? $this->users->searchPaged('', $perPage, ($page - 1) * $perPage)
                : $this->users->searchPaged($query, $perPage, ($page - 1) * $perPage),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'query' => $query,
            'etat' => '',
        ];
    }

    /**
     * Résout un pseudo vers l'identifiant du dossier, si le membre existe.
     *
     * Sert la recherche rapide de la barre supérieure : un clic doit mener au
     * dossier, pas à une liste qu'il faudrait encore filtrer. Si le pseudo est
     * inconnu ou vide, la liste filtrée fait foi.
     */
    public function quickSearch(string $query): ?int
    {
        $query = mb_substr(trim($query), 0, 32);

        return $query === '' ? null : $this->users->findByUsername($query)?->id;
    }

    /**
     * Dossier d'un membre : compte, rôle, stats, restrictions, avertissements
     * et notes internes.
     *
     * @return array<string, mixed>
     */
    public function dossier(int $userId): array
    {
        $user = $this->users->findById($userId) ?? throw new NotFoundException('Membre introuvable.');

        $role = $this->roles->find($user->primaryRoleId);
        $hitAndRuns = $this->hitAndRuns->statsForUser($userId);

        return [
            'user' => $user,
            'role' => $role,
            'restriction_label' => self::RESTRICTION_LEVELS[$user->restrictionLevel] ?? (string) $user->restrictionLevel,
            'warnings_active' => $this->warnings->activeForUser($userId),
            'warnings_history' => $this->warnings->historyForUser($userId),
            'notes' => $this->userNotes->forUser($userId),
            'ratio' => $user->ratio(),
            'effective_upload' => $user->effectiveUpload(),
            'downloaded' => $user->downloaded,
            'bonus_points' => $user->bonusPoints,
            'seniority_days' => $user->seniorityDays(),
            'level' => $user->level,
            'reputation' => $user->reputation,
            'secondary_roles' => $this->roles->secondaryRolesRaw($userId),
            'module_bans' => $this->bans->forUser($userId),
            'hit_and_runs' => [
                'pending' => (int) ($hitAndRuns['pending'] ?? 0),
                'cleared' => (int) ($hitAndRuns['cleared'] ?? 0),
                'expired' => (int) ($hitAndRuns['expired'] ?? 0),
                'waived' => (int) ($hitAndRuns['waived'] ?? 0),
            ],
            'trust' => $this->trust->forUser($userId),
            'restriction_history' => $this->restrictions->historyForUser($userId),
        ];
    }

    /**
     * Interdit un module (forum, jeux, messagerie) à un membre.
     *
     * Complément du niveau de restriction, qui ne touche que le compte entier :
     * ici une seule activité est coupée, et le reste du compte vit normalement.
     */
    public function setModuleBan(int $targetId, string $module, ?string $reason, int $staffId): void
    {
        if (!in_array($module, ModuleBanRepository::MODULES, true)) {
            throw new ForbiddenException('Module inconnu.');
        }

        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');

        $this->assertCanModify($targetId, $staffId, $target->primaryRoleId);

        $libelle = ModuleBanRepository::MODULE_LABELS[$module] ?? $module;
        $motif = $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, 500);

        $this->bans->set($targetId, $module, $motif, $staffId);

        $this->notifications->notify(
            $targetId,
            'restriction',
            sprintf('Votre accès au module « %s » a été suspendu.', $libelle),
            '/tableau-de-bord',
            $staffId,
        );

        $this->log->record(
            $staffId,
            'ban.module',
            'user',
            $targetId,
            sprintf(
                'Interdiction « %s » pour %s%s',
                $libelle,
                $target->username,
                $motif === null ? '' : ' — ' . $motif,
            ),
        );
    }

    /**
     * Lève l'interdiction d'un module.
     */
    public function removeModuleBan(int $targetId, string $module, int $staffId): void
    {
        if (!in_array($module, ModuleBanRepository::MODULES, true)) {
            throw new ForbiddenException('Module inconnu.');
        }

        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');

        $this->assertCanModify($targetId, $staffId, $target->primaryRoleId);

        $libelle = ModuleBanRepository::MODULE_LABELS[$module] ?? $module;

        $this->bans->remove($targetId, $module);

        $this->notifications->notify(
            $targetId,
            'restriction',
            sprintf('Votre accès au module « %s » est rétabli.', $libelle),
            '/tableau-de-bord',
            $staffId,
        );

        $this->log->record(
            $staffId,
            'ban.module_removed',
            'user',
            $targetId,
            sprintf('Interdiction « %s » levée pour %s', $libelle, $target->username),
        );
    }

    /**
     * Accorde un rôle secondaire, éventuellement temporaire.
     *
     * Les rôles secondaires s'ajoutent au rôle principal : leurs permissions
     * s'unissent. C'est ce qui permet de confier une charge pour un temps —
     * une modération de renfort, un accès technique — sans déclasser le rôle
     * d'origine ni le rendre définitif.
     *
     * @param string|null $expiresAt Échéance, ou null pour un rôle permanent.
     */
    public function grantSecondaryRole(int $targetId, int $roleId, int $staffId, ?string $expiresAt = null): void
    {
        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');
        $role = $this->roles->find($roleId) ?? throw new NotFoundException('Rôle introuvable.');

        $this->assertCanModify($targetId, $staffId, $target->primaryRoleId);

        // Un rôle secondaire ne doit pas dépasser ce que celui qui l'accorde
        // peut lui-même occuper, sinon la hiérarchie se contourne d'un clic.
        $this->assertCanGrant($staffId, (int) $role['id']);

        // Le champ HTML rend « 2026-09-01T12:00 » : converti ici, sinon la
        // base reçoit un format qu'elle interprète mal et le journal affiche
        // une chaîne technique.
        $echeance = $expiresAt === null || trim($expiresAt) === ''
            ? null
            : (date_create_immutable($expiresAt) ?: null)?->format('Y-m-d H:i:s');

        $this->roles->grantSecondary($targetId, $roleId, $staffId, $echeance);
        $this->permissions->forget($targetId);

        $this->log->record(
            $staffId,
            'role.secondary_granted',
            'user',
            $targetId,
            sprintf(
                '%s reçoit « %s »%s',
                $target->username,
                (string) $role['display_name'],
                $echeance === null ? ' (permanent)' : ' jusqu\'au ' . $echeance,
            ),
        );
    }

    /**
     * Retire un rôle secondaire.
     */
    public function revokeSecondaryRole(int $targetId, int $roleId, int $staffId): void
    {
        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');
        $role = $this->roles->find($roleId) ?? throw new NotFoundException('Rôle introuvable.');

        $this->assertCanModify($targetId, $staffId, $target->primaryRoleId);

        $this->roles->revokeSecondary($targetId, $roleId);
        $this->permissions->forget($targetId);

        $this->log->record(
            $staffId,
            'role.secondary_revoked',
            'user',
            $targetId,
            sprintf('%s perd « %s »', $target->username, (string) $role['display_name']),
        );
    }

    /**
     * Change le niveau de restriction d'un membre.
     *
     * Un membre du staff ne se restreint qu'avec l'accord de l'administration :
     * le niveau 0 (lever une restriction) reste toujours possible pour sortir
     * d'une erreur.
     */
    public function setRestriction(int $targetId, int $level, int $staffId, ?string $reason): void
    {
        if (!isset(self::RESTRICTION_LEVELS[$level])) {
            throw new ForbiddenException('Niveau de restriction inconnu.');
        }

        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');

        if ($level > 0) {
            $this->assertCanModify($targetId, $staffId, $target->primaryRoleId);
        }

        $this->users->update($targetId, ['restriction_level' => $level]);

        // Enregistrer dans l'historique : la restriction précédente est levée
        // et la nouvelle est consignée avec son auteur et sa raison.
        if ($level === 0) {
            $this->restrictions->markLifted($targetId, $staffId);
        } else {
            $this->restrictions->record(
                $targetId,
                $level,
                $staffId,
                $reason === null || $reason === '' ? null : mb_substr(trim($reason), 0, 255),
            );
        }

        // Le tracker décide seul à chaque annonce : sans cette poussée, une
        // restriction de téléchargement restait purement décorative — le
        // membre voyait la sanction sur le site et continuait de télécharger.
        // `restrictDownload()` existait depuis toujours et n'était appelé par
        // personne.
        $this->tracker->restrictDownload($targetId, $level < self::NIVEAU_SANS_TELECHARGEMENT);

        // Une sanction que la personne découvre en constatant que plus rien ne
        // fonctionne est une sanction ratée : elle doit pouvoir la comprendre
        // et la corriger.
        $this->notifications->notify(
            $targetId,
            'restriction',
            $level === 0
                ? 'La restriction sur votre compte a été levée'
                : sprintf('Votre compte est restreint : %s', self::RESTRICTION_LEVELS[$level] ?? (string) $level),
            '/tableau-de-bord',
            $staffId,
        );
        $this->permissions->forget($targetId);

        $this->log->record(
            $staffId,
            'restriction.set',
            'user',
            $targetId,
            sprintf(
                'Restriction %s (%d) pour %s%s',
                self::RESTRICTION_LEVELS[$level],
                $level,
                $target->username,
                $reason === null || $reason === '' ? '' : ' — ' . mb_substr($reason, 0, 200),
            ),
        );
    }

    /**
     * Change le rôle principal d'un membre.
     */
    public function changeRole(int $targetId, int $roleId, int $staffId): void
    {
        $target = $this->users->findById($targetId) ?? throw new NotFoundException('Membre introuvable.');
        $role = $this->roles->find($roleId) ?? throw new NotFoundException('Rôle introuvable.');

        $this->assertCanModify($targetId, $staffId, $target->primaryRoleId);

        // Le rôle attribué doit rester dans la portée de celui qui l'accorde :
        // vérifier seulement la cible permettait de promouvoir directement au
        // rang de propriétaire depuis n'importe quel poste de staff. Seul un
        // propriétaire peut nommer un autre propriétaire (canGrant).
        $this->assertCanGrant($staffId, $roleId);

        $this->users->update($targetId, ['primary_role_id' => $roleId]);
        $this->permissions->forget($targetId);

        $this->log->record(
            $staffId,
            'role.changed',
            'user',
            $targetId,
            sprintf('Rôle de %s changé vers %s', $target->username, (string) $role['display_name']),
        );
    }

    public static function restrictionLabel(int $level): string
    {
        return self::RESTRICTION_LEVELS[$level] ?? (string) $level;
    }

    /**
     * Rôles existants, du plus élevé au plus bas, pour le formulaire de rôle.
     *
     * @return array<int, array<string, mixed>>
     */
    public function roles(): array
    {
        return $this->roles->allOrdered();
    }

    /**
     * Hiérarchie (DATABASE.md) : un rôle inférieur ne modifie pas un rôle
     * supérieur, et personne ne modifie un propriétaire.
     */
    /**
     * Le rôle accordé doit rester dans la portée de celui qui l'accorde. La cible,
     * elle, est contrôlée à part par assertCanModify().
     */
    private function assertCanGrant(int $staffId, int $grantedRoleId): void
    {
        $staffRoleId = $this->users->findById($staffId)?->primaryRoleId ?? 0;

        if (!$this->permissions->canGrant($staffRoleId, $grantedRoleId)) {
            throw new ForbiddenException('Un rôle n’accorde qu’un rôle de rang inférieur.');
        }
    }

    private function assertCanModify(int $targetId, int $staffId, int $targetRoleId): void
    {
        if ($targetId === $staffId) {
            throw new ForbiddenException('Impossible de se restreindre soi-même.');
        }

        $staff = $this->users->findById($staffId);
        $staffRoleId = $staff?->primaryRoleId ?? 0;

        // La règle de DATABASE.md exige une priorité *strictement* supérieure.
        // La comparaison recopiée ici laissait passer l'égalité : deux
        // modérateurs de même rang pouvaient se sanctionner l'un l'autre.
        if (!$this->permissions->outranks($staffRoleId, $targetRoleId)) {
            throw new ForbiddenException('Un rôle ne modifie qu’un rôle de rang inférieur.');
        }
    }
}
