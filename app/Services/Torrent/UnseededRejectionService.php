<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\TorrentPublishRepository;

/**
 * Refus automatique des publications jamais mises en seed.
 *
 * Une publication ne peut être validée que si son auteur seede (« soit tu
 * seed, soit on valide pas »). Celle qui attend depuis plus de
 * `torrent.auto_reject_unseeded_hours` heures sans aucun seed de l'auteur est
 * refusée comme le ferait le staff : statut retiré, notification à l'auteur
 * avec le motif, ligne au journal de modération. Un tracker muet ne prouve
 * rien : seule une absence de seed confirmée par le tracker fait refuser.
 */
final class UnseededRejectionService
{
    public const SETTING = 'torrent.auto_reject_unseeded_hours';
    public const DEFAULT_HOURS = 48;

    /** Publications examinées au plus par passe. */
    private const LOT = 200;

    public function __construct(
        private readonly TorrentPublishRepository $publications,
        private readonly SeedVerificationService $seedCheck,
        private readonly TorrentValidationService $validation,
        private readonly SettingRepository $settings,
    ) {
    }

    /** Délai en heures ; 0 désactive le refus automatique. */
    public function hours(): int
    {
        return max(0, $this->settings->integer(self::SETTING, self::DEFAULT_HOURS));
    }

    public function reason(int $hours): string
    {
        return sprintf('Torrent non mis en seed dans les %d heures après sa publication.', $hours);
    }

    /**
     * @return array{rejected: int, seeding: int, unknown: int}
     */
    public function run(): array
    {
        $counts = ['rejected' => 0, 'seeding' => 0, 'unknown' => 0];
        $hours = $this->hours();

        if ($hours === 0) {
            return $counts;
        }

        $refs = $this->publications->pendingOlderThan($hours, self::LOT);
        $seeds = $this->seedCheck->statuses(array_column($refs, 'uploader_id', 'id'));

        foreach ($refs as $ref) {
            $statut = $seeds[$ref['id']] ?? SeedVerificationService::INCONNU;

            if ($statut === SeedVerificationService::SEEDE) {
                $counts['seeding']++;
                continue;
            }

            if ($statut !== SeedVerificationService::NON_SEEDE) {
                $counts['unknown']++;
                continue;
            }

            try {
                $this->validation->reject($ref['id'], null, $this->reason($hours));
                $counts['rejected']++;
            } catch (NotFoundException) {
                // Tranchée par le staff entre-temps : rien à faire.
            }
        }

        return $counts;
    }
}
