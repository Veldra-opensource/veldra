<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\Torrent\UnseededRejectionService;

/**
 * Refuse les publications en attente restées sans seed au-delà du délai
 * réglé (`torrent.auto_reject_unseeded_hours`). Passe toutes les heures.
 */
final class UnseededRejectionTask implements Task
{
    public function __construct(
        private readonly UnseededRejectionService $rejections,
    ) {
    }

    public function name(): string
    {
        return 'unseeded-rejection';
    }

    public function interval(): int
    {
        return 60;
    }

    public function run(): string
    {
        $counts = $this->rejections->run();

        return sprintf(
            '%d refusée(s), %d en seed, %d sans réponse du tracker',
            $counts['rejected'],
            $counts['seeding'],
            $counts['unknown'],
        );
    }
}
