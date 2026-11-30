<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Repositories\SettingRepository;

/**
 * Pousse au tracker l'ensemble des règles de comptabilisation.
 *
 * Le même bloc — lire trois réglages, appeler `syncPolicy` — était recopié
 * dans `bin/sync-stats`, `bin/sync-tracker` et le service de maintenance.
 * Trois copies, donc trois occasions d'oublier une règle : l'événement
 * d'upload aurait été poussé par le cron et pas par la maintenance, et le
 * facteur aurait disparu à chaque bascule de maintenance.
 *
 * Ici, une seule description de ce que le tracker doit savoir.
 */
final class TrackerPolicyService
{
    public function __construct(
        private readonly SettingRepository $settings,
        private readonly TrackerSyncService $tracker,
        private readonly UploadEventService $evenements,
    ) {
    }

    /**
     * Envoie l'état courant.
     *
     * `$maintenance` peut être forcé : la bascule de maintenance pousse avant
     * que le réglage ne soit relu ailleurs, et doit décrire l'état qu'elle
     * vient d'établir.
     */
    public function push(?bool $maintenance = null): void
    {
        $ferme = $maintenance ?? $this->settings->boolean('site.maintenance', false);

        $this->tracker->syncPolicy(
            $this->settings->integer('torrent.public_upload_percent', 30),
            $ferme && $this->settings->boolean('site.maintenance_tracker', false),
            $this->evenements->multiplier(),
            $this->evenements->until(),
        );
    }
}
