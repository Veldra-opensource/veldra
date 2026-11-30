<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Repositories\UserRankingRepository;

/**
 * Classements communautaires (FEATURES.md).
 *
 * Chaque classement est une liste bornée de membres triés sur une métrique :
 * seed, upload, réputation, ancienneté, contributions. Les comptes restreints
 * en sont exclus (ANTI_ABUSE.md).
 */
final class RankingsService
{
    public function __construct(
        private readonly Config $config,
        private readonly UserRankingRepository $rankings,
    ) {
    }

    /**
     * @return array<int, array{id: string, title: string, icon: string, rows: array<int, array<string, mixed>>}>
     */
    public function index(): array
    {
        $limit = max(1, (int) $this->config->get('site.pagination.rankings', 15));

        return [
            ['id' => 'seed', 'title' => 'Meilleur seed', 'icon' => 'share', 'rows' => $this->rankings->ranking('seed', $limit)],
            ['id' => 'upload', 'title' => 'Meilleur uploader', 'icon' => 'upload', 'rows' => $this->rankings->ranking('upload', $limit)],
            ['id' => 'reputation', 'title' => 'Meilleure réputation', 'icon' => 'star', 'rows' => $this->rankings->ranking('reputation', $limit)],
            ['id' => 'oldest', 'title' => 'Plus anciens membres', 'icon' => 'clock', 'rows' => $this->rankings->ranking('oldest', $limit)],
            ['id' => 'contributors', 'title' => 'Meilleurs contributeurs', 'icon' => 'trophy', 'rows' => $this->rankings->topContributors($limit)],
        ];
    }
}
