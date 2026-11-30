<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Core\Cache\CacheInterface;
use AtlasTorrent\Repositories\AchievementRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Notifie les membres dont le ratio tombe sous le seuil de publication.
 *
 * La notification n'est envoyée qu'une fois par membre et par 24h : un cache
 * par utilisateur évite le harcèlement. Les membres déjà restreints sont
 * exclus — ils ont un problème plus grave qu'un ratio bas.
 */
final class RatioAlertTask implements Task
{
    private const CACHE_KEY = 'cron:ratio-alert:';

    public function __construct(
        private readonly SettingRepository $settings,
        private readonly UserRepository $users,
        private readonly NotificationService $notifications,
        private readonly CacheInterface $cache,
        private readonly AchievementRepository $achievements,
    ) {
    }

    public function name(): string
    {
        return 'ratio-alert';
    }

    public function interval(): int
    {
        return 180;
    }

    public function run(): string
    {
        $threshold = (float) $this->settings->value('user.min_ratio_upload');

        if ($threshold <= 0) {
            return 'Seuil non configuré, ignoré.';
        }

        $members = $this->users->belowRatio($threshold);
        $notified = 0;

        foreach ($members as $member) {
            $key = self::CACHE_KEY . $member['id'];

            if ($this->cache->get($key) !== null || $this->achievements->hasUnlimitedRatio($member['id'])) {
                continue;
            }

            $this->notifications->notify(
                $member['id'],
                'warning',
                sprintf(
                    'Votre ratio (%s) est sous le seuil de %s. Continuez à seeder pour publier.',
                    number_format($member['ratio'], 2),
                    number_format($threshold, 2),
                ),
                '/ratio',
            );

            $this->cache->put($key, '1', 86400);
            ++$notified;
        }

        return sprintf('%d/%d membre(s) alerté(s)', $notified, count($members));
    }
}
