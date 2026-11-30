<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\EventRepository;
use AtlasTorrent\Services\EventService;

/**
 * Clôture automatique des concours arrivés à échéance.
 *
 * Toutes les minutes de garde (5 minutes) : les événements dont la date de
 * fin est dépassée reçoivent leur classement final et leurs prix en points
 * bonus. La clôture est idempotente : un événement déjà marqué clôturé n'est
 * jamais rejoué, même si deux passes se chevauchent.
 */
final class EventClosureTask implements Task
{
    public function __construct(
        private readonly EventRepository $events,
        private readonly EventService $service,
    ) {
    }

    public function name(): string
    {
        return 'event-closure';
    }

    public function interval(): int
    {
        return 5;
    }

    public function run(): string
    {
        $pending = $this->events->awaitingClosure();
        $credited = 0;
        $closed = 0;

        foreach ($pending as $event) {
            ++$closed;
            $credited += $this->service->close((int) $event['id']);
        }

        return sprintf(
            '%d concours clôturé(s), %d récompense(s) versée(s)',
            $closed,
            $credited,
        );
    }
}
