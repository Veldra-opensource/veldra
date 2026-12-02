<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Services\TrackerClient;

/**
 * Preuve de seed d'une publication en attente.
 *
 * Règle de validation : soit l'auteur seede, soit on ne valide pas. Le
 * tracker connaît les torrents en attente (poussés à l'upload) et accepte les
 * annonces : l'auteur peut donc mettre son client en seed avant la validation.
 * Ce service lit la preuve — un pair en seed frais de l'auteur — pour la file
 * de modération et pour le geste de validation lui-même.
 *
 * Trois issues, jamais deux : `seed` (preuve lue), `no_seed` (le tracker
 * répond, pas de seed), `unknown` (tracker muet ou non configuré — aucune
 * preuve ne peut être lue, donc rien à valider).
 */
final class SeedVerificationService
{
    public const SEEDE = TrackerClient::SEED_ACTIF;
    public const NON_SEEDE = TrackerClient::SEED_ABSENT;
    public const INCONNU = TrackerClient::SEED_INCONNU;

    public function __construct(
        private readonly TrackerClient $tracker,
    ) {
    }

    /**
     * Statut de seed de l'auteur sur son torrent en attente.
     */
    public function status(int $torrentId, int $uploaderId): string
    {
        if ($torrentId <= 0 || $uploaderId <= 0) {
            return self::INCONNU;
        }

        return $this->tracker->seedStatus($torrentId, $uploaderId);
    }

    /**
     * Preuve de seed de toute une liste de publications, lue de front.
     *
     * @param array<int, int> $uploaderByTorrent Auteur par identifiant de torrent.
     * @return array<int, string> SEEDE, NON_SEEDE ou INCONNU par torrent.
     */
    public function statuses(array $uploaderByTorrent): array
    {
        $pairs = [];

        foreach ($uploaderByTorrent as $torrentId => $uploaderId) {
            $pairs[(string) $torrentId] = ['torrent_id' => (int) $torrentId, 'user_id' => $uploaderId];
        }

        $statuts = [];

        foreach ($this->tracker->seedStatuses($pairs) as $key => $statut) {
            $statuts[(int) $key] = $statut;
        }

        return $statuts;
    }
}
