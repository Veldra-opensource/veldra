<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\PromotionService;

/**
 * Évalue la promotion automatique de chaque membre (FEATURES.md).
 *
 * PromotionService::evaluate ne promeut jamais un membre du staff ou
 * restreint, et ne rétrograde jamais : l'appeler pour tous est sans risque.
 */
final class PromotionTask implements Task
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PromotionService $promotion,
    ) {
    }

    public function name(): string
    {
        return 'promotion';
    }

    public function interval(): int
    {
        return 360;
    }

    public function run(): string
    {
        $ids = $this->users->allIds();
        $promoted = 0;

        foreach ($ids as $id) {
            if ($this->promotion->evaluate($id) !== null) {
                ++$promoted;
            }
        }

        return sprintf('%d/%d membre(s) promu(s)', $promoted, count($ids));
    }
}
