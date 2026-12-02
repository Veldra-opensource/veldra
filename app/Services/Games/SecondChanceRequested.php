<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

use RuntimeException;

/**
 * Signal interne : la partie perdue doit être rejouée (bonus mobile).
 *
 * Levé par `GameService::settle()` avant toute écriture, intercepté par
 * `GameService::play()`. Ne sort jamais du service.
 */
final class SecondChanceRequested extends RuntimeException
{
}
