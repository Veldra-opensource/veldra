<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\RestrictionDecayService;

/**
 * Fait redescendre les restrictions dont les infractions Hit & Run ont vieilli.
 */
final class RestrictionDecayTask implements Task
{
    public function __construct(
        private readonly RestrictionDecayService $decay,
    ) {
    }

    public function name(): string
    {
        return 'restriction-decay';
    }

    public function interval(): int
    {
        return 3600;
    }

    public function run(): string
    {
        return $this->decay->relax();
    }
}
