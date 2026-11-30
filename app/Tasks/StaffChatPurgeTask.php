<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Services\Staff\StaffChatAttachmentService;

/**
 * Purge le chat staff : messages et images de plus de 14 jours.
 *
 * La rétention est configurable (site.uploads.staff-chat.retention_days)
 * mais plafonnée à 14 jours — aucune discussion du staff n'est conservée
 * au-delà, par politique de vie privée (SECURITY.md, Zero Log).
 */
final class StaffChatPurgeTask implements Task
{
    public function __construct(
        private readonly StaffChatAttachmentService $attachments,
        private readonly Config $config,
    ) {
    }

    public function name(): string
    {
        return 'staff-chat-purge';
    }

    public function interval(): int
    {
        return 360;
    }

    public function run(): string
    {
        $days = (int) $this->config->get('site.uploads.staff-chat.retention_days', 14);

        // Plafond strict : 14 jours maximum, quoi qu'il arrive.
        if ($days > 14 || $days < 1) {
            $days = 14;
        }

        $count = $this->attachments->purgeOlderThan($days);

        return sprintf('%d message(s) de plus de %d jour(s) purgé(s)', $count, $days);
    }
}
