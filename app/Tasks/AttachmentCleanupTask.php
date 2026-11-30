<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\Forum\ForumAttachmentService;
use AtlasTorrent\Services\Messages\MessageAttachmentService;

/**
 * Purge les pièces jointes orphelines (forum et messages).
 *
 * Les images uploadées non rattachées à un message dans le délai configuré
 * (cleanup_orphan_days) sont supprimées du disque et de la base.
 */
final class AttachmentCleanupTask implements Task
{
    public function __construct(
        private readonly ForumAttachmentService $forumAttachments,
        private readonly MessageAttachmentService $messageAttachments,
    ) {
    }

    public function name(): string
    {
        return 'attachment-cleanup';
    }

    public function interval(): int
    {
        return 360;
    }

    public function run(): string
    {
        $forum = $this->forumAttachments->purgeOrphans();
        $messages = $this->messageAttachments->purgeOrphans();

        return sprintf('%d forum + %d messages = %d orphelin(s) purgé(s)', $forum, $messages, $forum + $messages);
    }
}
