<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Mémoire des trackers publics qui répondent — et de ceux qui se taisent.
 *
 * Sur une collection réelle, quatre hôtes sur une trentaine sont encore
 * vivants. Les autres sont interrogés à chaque passage et consomment leur
 * délai d'attente entier avant d'échouer : ils représentent l'essentiel du
 * coût du relevé, pour aucune information.
 *
 * Un hôte muet n'est pas condamné pour autant. Une panne se répare, et un
 * tracker écarté définitivement ne reviendrait jamais dans le catalogue. Il
 * est donc mis à l'écart un temps croissant avec ses échecs, puis retenté.
 */
final class TrackerProbeRepository
{
    /** En deçà, on interroge sans se poser de question. */
    private const SEUIL_ECHECS = 5;

    /** Mise à l'écart maximale : au-delà, plus rien ne serait jamais retenté. */
    private const REPOS_MAX_HEURES = 24;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Hôtes à ne pas interroger pour l'instant.
     *
     * Retourné en bloc plutôt qu'interrogé hôte par hôte : le relevé traite
     * des centaines de torrents par passage, et la liste des trackers connus
     * tient en quelques dizaines de lignes.
     *
     * @return array<string, true>
     */
    public function silencedHosts(): array
    {
        $rows = $this->connection->select(
            'SELECT `host`, `failures`, `last_try_at` FROM `tracker_probes` WHERE `failures` >= :seuil',
            ['seuil' => self::SEUIL_ECHECS],
        );

        $ecartes = [];

        foreach ($rows as $row) {
            // Le repos double à chaque échec au-delà du seuil, plafonné à un
            // jour : un tracker en panne passagère revient vite, un tracker
            // mort n'est plus interrogé qu'une fois par jour.
            $echecs = (int) $row['failures'];
            $heures = min(self::REPOS_MAX_HEURES, 2 ** min(10, $echecs - self::SEUIL_ECHECS));
            $prochaine = strtotime((string) $row['last_try_at']) + $heures * 3600;

            if ($prochaine > time()) {
                $ecartes[(string) $row['host']] = true;
            }
        }

        return $ecartes;
    }

    /**
     * Enregistre le résultat d'une tentative.
     *
     * Une réussite remet le compteur à zéro : un tracker qui répond de nouveau
     * ne traîne pas la dette de ses pannes passées.
     */
    public function record(string $host, bool $ok): void
    {
        if ($host === '') {
            return;
        }

        $this->connection->execute(
            'INSERT INTO `tracker_probes` (`host`, `failures`, `last_ok_at`, `last_try_at`)
             VALUES (:host, :echecs, :reussite, NOW())
             ON DUPLICATE KEY UPDATE
                `failures` = IF(:ok_maj = 1, 0, `failures` + 1),
                `last_ok_at` = IF(:ok_date = 1, NOW(), `last_ok_at`),
                `last_try_at` = NOW()',
            [
                'host' => $host,
                'echecs' => $ok ? 0 : 1,
                'reussite' => $ok ? date('Y-m-d H:i:s') : null,
                'ok_maj' => $ok ? 1 : 0,
                'ok_date' => $ok ? 1 : 0,
            ],
        );
    }

    /**
     * État des trackers connus, pour le diagnostic.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->connection->select(
            'SELECT `host`, `failures`, `last_ok_at`, `last_try_at`
             FROM `tracker_probes` ORDER BY `failures`, `host`',
        );
    }
}
