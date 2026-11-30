<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\TrackerClient;

/**
 * Concordance des comptes entre le site et le tracker.
 *
 * Un compte absent de la base du tracker ne peut plus rien annoncer : son
 * client reçoit « passkey inconnue » et son ratio se fige, sans que rien sur le
 * site ne le signale. C'est exactement la panne rencontrée sur les torrents,
 * transposée aux membres — et elle est plus silencieuse encore, puisqu'elle ne
 * se voit que du poste de la personne touchée.
 *
 * Les comptes ne sont poussés qu'à l'inscription : une base de tracker perdue,
 * restaurée, ou repartie de zéro laisse tout le monde dehors sans avertir.
 *
 * Rien n'est écrit : c'est un constat. La réparation passe par la
 * synchronisation complète.
 */
final class AccountDiagnosticService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TrackerClient $tracker,
    ) {
    }

    /**
     * Compare les comptes du site à ceux que le tracker reconnaît.
     *
     * @return array{
     *     tracker_ok: bool,
     *     total: int,
     *     connus: int,
     *     manquants: list<array{id: int, username: string}>
     * }
     */
    public function audit(): array
    {
        $ids = $this->users->allIds();

        if ($ids === []) {
            return ['tracker_ok' => true, 'total' => 0, 'connus' => 0, 'manquants' => []];
        }

        $stats = $this->tracker->userStats($ids);

        // Un tracker muet renvoie un tableau vide, exactement comme un tracker
        // qui ne connaîtrait personne. Les confondre ferait déclarer tous les
        // comptes perdus à chaque panne réseau.
        if ($stats === []) {
            return ['tracker_ok' => false, 'total' => count($ids), 'connus' => 0, 'manquants' => []];
        }

        $manquants = [];

        foreach ($ids as $id) {
            if (isset($stats[$id])) {
                continue;
            }

            $user = $this->users->findById($id);

            $manquants[] = [
                'id' => $id,
                'username' => $user?->username ?? 'compte introuvable',
            ];
        }

        return [
            'tracker_ok' => true,
            'total' => count($ids),
            'connus' => count($ids) - count($manquants),
            'manquants' => $manquants,
        ];
    }
}
