<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Cache\CacheInterface;

/**
 * État du tracker affiché aux membres (en ligne / hors ligne).
 *
 * Interroger le tracker peut prendre jusqu'au délai du client HTTP quand il
 * est éteint : le rendu d'une page ne le fait donc jamais. Il lit seulement
 * le dernier état connu (`cached`) ; la vérification réelle (`refresh`) passe
 * par un appel en arrière-plan, et son résultat est partagé par tous les
 * visiteurs pendant 30 secondes.
 */
final class TrackerStatusService
{
    private const KEY = 'tracker:status';
    private const TTL = 30;

    public function __construct(
        private readonly TrackerClient $tracker,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * Dernier état connu, sans contacter le tracker.
     *
     * @return array{online: bool, peers: int, checked_at: int}|null
     */
    public function cached(): ?array
    {
        $etat = $this->cache->get(self::KEY);

        return is_array($etat) ? $etat : null;
    }

    /**
     * État courant, vérifié auprès du tracker au plus une fois par 30 s.
     *
     * @return array{online: bool, peers: int, checked_at: int}
     */
    public function refresh(): array
    {
        return $this->cache->remember(self::KEY, self::TTL, function (): array {
            $stats = $this->tracker->stats();

            return [
                'online' => $stats !== [],
                'peers' => (int) ($stats['peers'] ?? 0),
                'checked_at' => time(),
            ];
        });
    }
}
