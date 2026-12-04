<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Services\TrackerClient;

/** Live swarm counters for the current page of the staff catalogue. */
final class AdminTorrentStats
{
    public function __construct(private readonly TrackerClient $tracker)
    {
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public function hydrate(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if (in_array($item['status'], ['active', 'pending'], true)) {
                $ids[] = (int) $item['id'];
            }
        }

        $stats = $ids === [] ? [] : $this->tracker->torrentStats($ids);
        foreach ($items as &$item) {
            if ($item['status'] === 'removed') {
                continue;
            }
            $live = $stats[(int) $item['id']] ?? null;
            $item['seeders'] = (int) ($live['seeders'] ?? $item['seeders'])
                + (int) ($item['public_seeders'] ?? 0);
            $item['leechers'] = (int) ($live['leechers'] ?? $item['leechers'])
                + (int) ($item['public_leechers'] ?? 0);
        }
        unset($item);

        return $items;
    }
}
