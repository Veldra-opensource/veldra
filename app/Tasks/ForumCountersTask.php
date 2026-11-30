<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\Forum\ForumCounters;

/**
 * Resynchronise les compteurs dénormalisés du forum.
 *
 * Les compteurs (messages par sujet, sujets par forum) peuvent diverger
 * après une intervention directe en base ou un bug. Cette passe régulière
 * les recalcule depuis la réalité. Idempotente.
 */
final class ForumCountersTask implements Task
{
    public function __construct(
        private readonly ForumCounters $counters,
    ) {
    }

    public function name(): string
    {
        return 'forum-counters';
    }

    public function interval(): int
    {
        return 720;
    }

    public function run(): string
    {
        $forums = $this->counters->refreshAll();

        return sprintf('%d forum(s) resynchronisé(s)', $forums);
    }
}
