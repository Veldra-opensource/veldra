<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Cache\CacheInterface;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Services\Forum\ForumCounters;
use AtlasTorrent\Services\TrackerPolicyService;

/**
 * Outils de maintenance (FEATURES.md — Administration).
 *
 * Actions d'exploitation : mode maintenance, purge du cache applicatif,
 * resynchronisation des compteurs du forum. Chacune est tracée dans le journal
 * de modération, pour que personne ne manipule le site dans l'ombre.
 */
final class MaintenanceService
{
    public function __construct(
        private readonly SettingRepository $settings,
        private readonly CacheInterface $cache,
        private readonly ForumCounters $forumCounters,
        private readonly ModerationLogService $log,
        private readonly TrackerPolicyService $politique,
    ) {
    }

    public function isMaintenance(): bool
    {
        return $this->settings->boolean('site.maintenance', false);
    }

    public function setMaintenance(bool $enabled, int $staffId): void
    {
        $this->settings->set('site.maintenance', $enabled ? '1' : '0');

        // Le tracker est un service distinct : sans cette poussée, il
        // continuerait de servir les annonces et les ratios bougeraient
        // pendant qu'on travaille dessus. Poussé maintenant, et non au
        // prochain passage du cron — une maintenance ne s'attend pas.
        $this->politique->push($enabled);

        $this->log->record(
            $staffId,
            $enabled ? 'maintenance.enabled' : 'maintenance.disabled',
            'site',
            null,
            $enabled ? 'Mode maintenance activé' : 'Mode maintenance levé',
        );
    }

    public function clearCache(int $staffId): void
    {
        $this->cache->flush();

        $this->log->record($staffId, 'cache.cleared', 'site', null, 'Cache applicatif purgé');
    }

    public function rebuildCounters(int $staffId): int
    {
        $forums = $this->forumCounters->refreshAll();

        $this->log->record(
            $staffId,
            'counters.rebuilt',
            'forum',
            null,
            sprintf('Compteurs du forum resynchronisés (%d forums)', $forums),
        );

        return $forums;
    }
}
