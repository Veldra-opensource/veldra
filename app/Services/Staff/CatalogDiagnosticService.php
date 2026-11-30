<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\SwarmHistoryRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\TrackerClient;

/**
 * État de santé du catalogue entier, vu du tracker.
 *
 * Le diagnostic par torrent suppose de savoir lequel est cassé. C'est
 * précisément ce qu'on ignore : un torrent non enregistré auprès du tracker
 * s'affiche normalement au catalogue et échoue silencieusement à l'annonce.
 * Ce service donne la vue d'ensemble qui manquait.
 *
 * Rien n'est écrit : c'est un constat, pas une réparation.
 */
final class CatalogDiagnosticService
{
    /** Aucun pair nulle part : le torrent est intéléchargeable. */
    public const MORT = 'mort';

    /** Le tracker ignore ce torrent : personne ne peut l'annoncer. */
    public const NON_ENREGISTRE = 'non_enregistre';

    /** Des pairs, mais trop peu de seedeurs pour tenir. */
    public const FRAGILE = 'fragile';

    /** Rien à signaler. */
    public const SAIN = 'sain';

    private const FRAGILE_DEFAUT = 2;

    public function __construct(
        private readonly TorrentRepository $torrents,
        private readonly TrackerClient $tracker,
        private readonly SettingRepository $settings,
        private readonly SwarmHistoryRepository $history,
    ) {
    }

    /**
     * Seuil en dessous duquel un torrent est jugé fragile.
     */
    public function seuilFragile(): int
    {
        return max(1, $this->settings->integer('diagnostic.fragile_seeders', self::FRAGILE_DEFAUT));
    }

    /**
     * Passe le catalogue en revue et classe ce qui ne va pas.
     *
     * @return array{
     *     tracker_ok: bool,
     *     total: int,
     *     compte: array<string, int>,
     *     seuil: int,
     *     items: list<array{id: int, title: string, is_public: bool, etat: string, seeders: int, leechers: int, public_seeders: int}>,
     *     declin: list<array{torrent_id: int, title: string, actuel: int, sommet: int}>
     * }
     */
    public function audit(): array
    {
        $catalogue = $this->torrents->allActiveForDiagnostic();
        $ids = array_column($catalogue, 'id');
        $stats = $ids === [] ? [] : $this->tracker->torrentStats($ids);

        // Distinguer « le tracker ne connaît aucun de ces torrents » de « le
        // tracker est muet » : sans cette nuance, une panne ferait apparaître
        // le catalogue entier comme non enregistré, et enverrait réparer mille
        // torrents qui n'ont rien.
        $trackerOk = $stats !== [] || $ids === [];

        $seuil = $this->seuilFragile();
        $items = [];
        $compte = [
            self::NON_ENREGISTRE => 0,
            self::MORT => 0,
            self::FRAGILE => 0,
            self::SAIN => 0,
        ];

        foreach ($catalogue as $torrent) {
            $connu = isset($stats[$torrent['id']]);
            $seeders = $connu ? (int) $stats[$torrent['id']]['seeders'] : 0;
            $leechers = $connu ? (int) $stats[$torrent['id']]['leechers'] : 0;

            // Un torrent public vit aussi ailleurs : ses seedeurs publics
            // comptent pour dire s'il est mort, pas pour dire s'il est
            // enregistré chez nous.
            $seedersTotal = $seeders + ($torrent['is_public'] ? $torrent['public_seeders'] : 0);

            $etat = match (true) {
                $trackerOk && !$connu => self::NON_ENREGISTRE,
                $seedersTotal === 0 => self::MORT,
                $seedersTotal <= $seuil => self::FRAGILE,
                default => self::SAIN,
            };

            ++$compte[$etat];

            if ($etat === self::SAIN) {
                continue;
            }

            $items[] = [
                'id' => $torrent['id'],
                'title' => $torrent['title'],
                'is_public' => $torrent['is_public'],
                'etat' => $etat,
                'seeders' => $seeders,
                'leechers' => $leechers,
                'public_seeders' => $torrent['public_seeders'],
            ];
        }

        // Le plus grave d'abord : un torrent que personne ne peut annoncer
        // passe avant un torrent simplement peu seedé.
        $rang = [self::NON_ENREGISTRE => 0, self::MORT => 1, self::FRAGILE => 2];

        usort($items, static function (array $a, array $b) use ($rang): int {
            return [$rang[$a['etat']], $a['seeders']] <=> [$rang[$b['etat']], $b['seeders']];
        });

        // L'effondrement ne se voit pas sur une photographie : un torrent
        // tombé de douze seedeurs à quatre reste « sain » dans l'absolu, et va
        // très mal. Il faut l'historique pour le dire.
        $declin = $this->history->declining(
            max(2, $this->settings->integer('diagnostic.decline_days', 14)),
            max(1, $this->settings->integer('diagnostic.decline_percent', 50)),
        );

        return [
            'declin' => $declin,
            'tracker_ok' => $trackerOk,
            'total' => count($catalogue),
            'compte' => $compte,
            'seuil' => $seuil,
            'items' => $items,
        ];
    }
}
