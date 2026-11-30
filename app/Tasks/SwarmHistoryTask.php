<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\SwarmHistoryRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\TrackerClient;

/**
 * Relève la population de chaque essaim, un point par jour.
 *
 * Sans cette mémoire, un torrent ne peut être signalé qu'une fois mort — mais
 * pas pendant qu'il meurt, c'est-à-dire au seul moment où il était encore
 * temps d'agir. C'est ce relevé qui permet de déclencher une prime ou un
 * freeleech avant qu'il n'y ait plus personne à qui les offrir.
 *
 * Ne consigne que des nombres : ni compte, ni adresse, ni pair identifiable.
 */
final class SwarmHistoryTask implements Task
{
    private const RETENTION_DEFAUT = 90;

    public function __construct(
        private readonly TorrentRepository $torrents,
        private readonly SwarmHistoryRepository $history,
        private readonly TrackerClient $tracker,
        private readonly SettingRepository $settings,
    ) {
    }

    public function name(): string
    {
        return 'swarm-history';
    }

    /**
     * Toutes les six heures : la table ne garde qu'un point par jour, relever
     * plus souvent ne fait qu'affiner ce point sans en créer d'autre.
     */
    public function interval(): int
    {
        return 360;
    }

    public function run(): string
    {
        if (!$this->settings->boolean('swarm.history_enabled', true)) {
            return 'Historique d\'essaim désactivé.';
        }

        $catalogue = $this->torrents->allActiveForDiagnostic();

        if ($catalogue === []) {
            return 'Aucun torrent à relever.';
        }

        $stats = $this->tracker->torrentStats(array_column($catalogue, 'id'));

        // Un tracker muet ne doit pas inscrire une journée à zéro : la courbe
        // montrerait un effondrement qui n'a pas eu lieu, et déclencherait des
        // alertes sur un catalogue en bonne santé.
        if ($stats === []) {
            return 'Tracker injoignable : aucun relevé inscrit.';
        }

        $releves = 0;

        foreach ($catalogue as $torrent) {
            if (!isset($stats[$torrent['id']])) {
                continue;
            }

            $this->history->record(
                $torrent['id'],
                (int) $stats[$torrent['id']]['seeders'],
                (int) $stats[$torrent['id']]['leechers'],
                $torrent['is_public'] ? $torrent['public_seeders'] : 0,
            );
            ++$releves;
        }

        $purges = $this->history->purge(
            max(7, $this->settings->integer('swarm.history_days', self::RETENTION_DEFAUT)),
        );

        return sprintf(
            '%d essaim(s) relevé(s), %d relevé(s) périmé(s) purgé(s).',
            $releves,
            $purges,
        );
    }
}
