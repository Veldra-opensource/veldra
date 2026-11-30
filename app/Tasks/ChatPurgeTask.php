<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\Community\ChatService;

/**
 * Purge le chat global : un message ne survit pas à la durée de rétention
 * (7 jours par défaut, 14 au plus — Zero Log).
 */
final class ChatPurgeTask implements Task
{
    public function __construct(private readonly ChatService $chat)
    {
    }

    public function name(): string
    {
        return 'chat-purge';
    }

    public function interval(): int
    {
        return 360;
    }

    public function run(): string
    {
        return sprintf(
            '%d message(s) de chat de plus de %d jour(s) purgé(s)',
            $this->chat->purge(),
            $this->chat->retentionDays(),
        );
    }
}
