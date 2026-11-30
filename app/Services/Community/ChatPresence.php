<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Core\Cache\CacheInterface;

/**
 * Nombre de membres présents dans chaque salon du chat.
 *
 * Tenu en cache, jamais en base : une présence n'a de sens que quelques
 * secondes, et la garder ferait un historique de connexion (Zero Log). Seuls
 * les nombres sortent d'ici, jamais la liste.
 */
final class ChatPresence
{
    private const KEY = 'chat:presence';

    /** Un membre compte tant qu'il a interrogé le chat il y a moins de 30 s. */
    private const WINDOW = 30;

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    /**
     * Place le membre dans le salon qu'il regarde (et seulement celui-là),
     * puis renvoie le nombre de présents par salon.
     *
     * @return array<string, int> slug => nombre de présents
     */
    public function touch(int $userId, string $slug): array
    {
        $maintenant = time();
        $presents = array_filter(
            (array) $this->cache->get(self::KEY, []),
            static fn (mixed $p): bool => is_array($p) && ($p[1] ?? 0) > $maintenant - self::WINDOW,
        );

        $presents[$userId] = [$slug, $maintenant];
        $this->cache->put(self::KEY, $presents, self::WINDOW * 2);

        $compte = [];

        foreach ($presents as [$salon]) {
            $compte[(string) $salon] = ($compte[(string) $salon] ?? 0) + 1;
        }

        return $compte;
    }
}
