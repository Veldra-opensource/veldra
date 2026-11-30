<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\WarningRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\Staff\WarningService;

/**
 * Notifie les membres dont un avertissement vient d'expirer.
 *
 * L'expiration est virtuelle (les requêtes filtrent par expires_at > NOW()),
 * mais le membre doit savoir que la sanction est levée. La fenêtre de 24h
 * dans le repository évite de renotifier à chaque passe.
 */
final class WarningExpiryTask implements Task
{
    public function __construct(
        private readonly WarningRepository $warnings,
        private readonly NotificationService $notifications,
    ) {
    }

    public function name(): string
    {
        return 'warning-expiry';
    }

    public function interval(): int
    {
        return 60;
    }

    public function run(): string
    {
        $expired = $this->warnings->recentlyExpired();
        $count = 0;

        foreach ($expired as $warning) {
            $this->notifications->notify(
                (int) $warning['user_id'],
                'warning',
                sprintf(
                    'Votre %s a expiré et est levé automatiquement.',
                    WarningService::levelLabel((int) $warning['level']),
                ),
                '/tableau-de-bord',
                subjectType: 'warning',
                subjectId: (int) $warning['id'],
            );
            ++$count;
        }

        return sprintf('%d expiration(s) notifiée(s)', $count);
    }
}
