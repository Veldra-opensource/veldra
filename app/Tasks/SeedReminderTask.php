<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\Torrent\SeedReminderService;

/**
 * Relance les auteurs dont la publication en attente n'est pas en seed.
 * Passe tous les quarts d'heure pour que le palier d'une heure tombe à l'heure.
 */
final class SeedReminderTask implements Task
{
    public function __construct(
        private readonly SeedReminderService $reminders,
    ) {
    }

    public function name(): string
    {
        return 'seed-reminder';
    }

    public function interval(): int
    {
        return 15;
    }

    public function run(): string
    {
        $counts = $this->reminders->run();

        return sprintf(
            '%d auteur(s) relancé(s), %d relance(s) non lue(s), %d trop récente(s), %d en seed, %d sans réponse du tracker',
            $counts['notified'],
            $counts['waiting'],
            $counts['spaced'],
            $counts['seeding'],
            $counts['unknown'],
        );
    }
}
