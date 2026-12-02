<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Promotion automatique par la réputation.
 *
 * FEATURES.md annonce que « la réputation peut débloquer rôles et avantages ».
 * Le registre de réputation rend la règle vérifiable : un membre franchit un
 * palier, son rôle suit.
 *
 * La promotion ne rétrograde jamais. Un score qui redescend — parce qu'un
 * message a été supprimé, par exemple — ne doit pas retirer un rôle acquis :
 * ce serait vécu comme une sanction alors que rien n'a été reproché.
 *
 * Les rôles du staff ne sont jamais touchés : on ne devient pas modérateur en
 * accumulant des points.
 */
final class PromotionService
{
    /**
     * Paliers, du plus élevé au plus bas.
     *
     * @var array<int, array{role: string, reputation: int, days: int}>
     */
    private const LADDER = [
        ['role' => 'confirmed', 'reputation' => 100, 'days' => 30],
        // 48h d'ancienneté suffisent, quelle que soit la réputation.
        ['role' => 'member', 'reputation' => 0, 'days' => 2],
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly SettingRepository $settings,
        private readonly NotificationService $notifier,
        private readonly PermissionService $permissions,
    ) {
    }

    /**
     * Évalue et applique la promotion d'un membre.
     *
     * @return string|null Nom du nouveau rôle, ou null si rien ne change.
     */
    public function evaluate(int $userId): ?string
    {
        if (!$this->enabled()) {
            return null;
        }

        $user = $this->users->findById($userId);

        if ($user === null) {
            return null;
        }

        $roleActuel = $this->roles->find($user->primaryRoleId);

        // Un compte du staff ou sous restriction ne suit pas cette échelle.
        if ($roleActuel === null || (int) $roleActuel['is_staff'] === 1 || $user->isRestricted()) {
            return null;
        }

        $anciennete = $user->seniorityDays();
        $prioriteActuelle = (int) $roleActuel['priority'];

        foreach (self::LADDER as $palier) {
            if ($user->reputation < $palier['reputation'] || $anciennete < $palier['days']) {
                continue;
            }

            $cible = $this->roles->findByName($palier['role']);

            // Jamais de rétrogradation : un rôle acquis reste acquis.
            if ($cible === null || (int) $cible['priority'] <= $prioriteActuelle) {
                return null;
            }

            if ((bool) $cible['is_staff']
                || !$this->users->applyPromotion($user->id, $user->primaryRoleId, (int) $cible['id'])) {
                return null;
            }
            $this->permissions->forget($user->id);

            $this->notifier->notify(
                $user->id,
                'promotion',
                sprintf('Vous êtes désormais %s', (string) $cible['display_name']),
                '/profil',
                subjectType: 'role',
                subjectId: (int) $cible['id'],
            );

            return (string) $cible['display_name'];
        }

        return null;
    }

    /**
     * Prochain rôle que le membre atteindra par la seule ancienneté, et quand.
     *
     * Ne retient que les paliers dont la réputation est déjà acquise : seul
     * le temps manque. Sert à dire à un nouveau membre combien de temps il lui
     * reste avant de pouvoir publier.
     *
     * @return array{role: string, label: string, at: int}|null null si aucune
     *         promotion automatique n'est en vue (désactivée, staff, compte
     *         restreint, ou aucun palier au-dessus).
     */
    public function nextBySeniority(int $userId): ?array
    {
        if (!$this->enabled()) {
            return null;
        }

        $user = $this->users->findById($userId);
        $roleActuel = $user !== null ? $this->roles->find($user->primaryRoleId) : null;
        $creation = $user !== null ? strtotime($user->createdAt) : false;

        if ($user === null || $roleActuel === null || $creation === false
            || (int) $roleActuel['is_staff'] === 1 || $user->isRestricted()) {
            return null;
        }

        // Du plus bas au plus haut : le premier palier atteignable est le prochain.
        foreach (array_reverse(self::LADDER) as $palier) {
            $cible = $this->roles->findByName($palier['role']);

            if ($cible === null || (int) $cible['priority'] <= (int) $roleActuel['priority']
                || (bool) $cible['is_staff'] || $user->reputation < $palier['reputation']) {
                continue;
            }

            return [
                'role' => $palier['role'],
                'label' => (string) $cible['display_name'],
                'at' => $creation + $palier['days'] * 86400,
            ];
        }

        return null;
    }

    private function enabled(): bool
    {
        return $this->settings->boolean('user.auto_promotion', true);
    }
}
