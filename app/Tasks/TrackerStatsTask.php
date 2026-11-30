<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\FreeleechService;
use AtlasTorrent\Services\ProgressionService;
use AtlasTorrent\Services\RewardService;
use AtlasTorrent\Services\TrackerClient;

/**
 * Synchronise les compteurs du tracker vers le web, puis en dérive les
 * points bonus, la progression et les récompenses.
 *
 * C'est le pendant planifié de bin/sync-stats : le tracker reste l'unique
 * source de vérité (TRACKER_ENGINE.md), cette copie locale la reflète.
 */
final class TrackerStatsTask implements Task
{
    public function __construct(
        private readonly TrackerClient $tracker,
        private readonly UserRepository $users,
        private readonly BonusService $bonus,
        private readonly ProgressionService $progression,
        private readonly RewardService $rewards,
        private readonly FreeleechService $freeleech,
    ) {
    }

    public function name(): string
    {
        return 'tracker-stats';
    }

    public function interval(): int
    {
        return 15;
    }

    public function run(): string
    {
        if (!$this->tracker->isConfigured()) {
            return 'Tracker non configuré, ignoré.';
        }

        $state = $this->freeleech->eventState();
        $this->tracker->syncFreeleechEvent($state['active'], $state['until_at'], $state['weekday']);

        $ids = $this->users->allIds();

        if ($ids === []) {
            return 'Aucun compte à synchroniser.';
        }

        // Le seuil pilote la mesure côté tracker : à zéro, il ne la calcule
        // même pas. C'est ce qui rend le réglage `bonus.rare_seed_*` effectif.
        $seuilRare = $this->bonus->rareSeedThreshold();
        $stats = $this->tracker->userStats($ids, $seuilRare);

        if ($stats === []) {
            return 'Aucune statistique remontée.';
        }

        $count = 0;
        $bonusTotal = 0.0;
        $primeTotal = 0.0;

        foreach ($ids as $id) {
            if (!isset($stats[$id])) {
                continue;
            }

            $stat = $stats[$id];
            $this->users->updateTrackerStats($id, $stat['uploaded'], $stat['downloaded'], $stat['seedtime_seconds']);

            $user = $this->users->findById($id);

            if ($user === null) {
                continue;
            }

            $bonusTotal += $this->bonus->earnSeedBonus($user);

            // La prime ne se verse qu'après le gain de base : elle n'ajoute que
            // le supplément, calculé sur le même temps de seed.
            if ($seuilRare > 0) {
                $primeTotal += $this->bonus->earnRareSeedBonus($user, $stat['rare_seedtime_seconds']);
            }

            $this->progression->evaluate($id);
            $this->rewards->onProgressChanged($id);
            ++$count;
        }

        return sprintf(
            '%d compte(s) sync, %s pts bonus, %s pts de prime rare',
            $count,
            number_format($bonusTotal, 1),
            number_format($primeTotal, 1),
        );
    }
}
