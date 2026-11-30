<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\PermissionService;

/**
 * Paramètres du site modifiables à chaud (FEATURES.md — Administration).
 *
 * L'écran d'administration ne modifie que des paramètres connus : une clé
 * inconnue est ignorée, jamais créée à la volée depuis un formulaire. Toute
 * modification est tracée dans le journal.
 */
final class SiteSettingsService
{
    public function __construct(
        private readonly SettingRepository $settings,
        private readonly ModerationLogService $log,
        private readonly PermissionService $permissions,
    ) {
    }

    /**
     * Paramètres par groupe, prêts pour l'écran de gestion.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function groups(): array
    {
        // « donation » a son propre écran (`/administration/donation`) : le
        // laisser ici le dupliquerait, avec le risque que les deux formulaires
        // divergent silencieusement.
        $groups = $this->settings->allByGroup();
        unset($groups['donation']);

        return $groups;
    }

    /**
     * Réglages du seul groupe « donation », pour l'écran dédié : mélanger ces
     * champs à la longue liste générale les aurait rendus difficiles à
     * retrouver.
     *
     * @return array<int, array<string, mixed>>
     */
    public function donationSettings(): array
    {
        return $this->settings->allByGroup()['donation'] ?? [];
    }

    /**
     * Enregistre les valeurs envoyées par le formulaire.
     *
     * @param array<string, string> $values Clé → valeur brute.
     */
    public function save(int $staffId, array $values): int
    {
        $saved = 0;

        foreach ($values as $key => $value) {
            $key = (string) $key;

            if (!is_string($value) || $key === '' || str_contains($key, '`')) {
                continue;
            }

            $before = $this->settings->value($key);

            if ($before === null) {
                continue;
            }

            if ($before === $value) {
                continue;
            }

            $this->settings->set($key, $value);
            $this->log->record($staffId, 'settings.changed', 'setting', null, $key);
            $saved++;
        }

        // La plupart des paramètres influent sur les permissions et le cache
        // du site ; un changement admin ne doit pas rester masqué.
        $this->permissions->forgetAll();

        return $saved;
    }
}
