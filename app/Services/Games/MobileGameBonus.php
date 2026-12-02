<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

use AtlasTorrent\Repositories\SettingRepository;

/**
 * Bonus de chance des parties jouées depuis l'application mobile.
 *
 * Règle, volontairement simple et publique : quand une partie instantanée
 * jouée depuis l'application est **entièrement perdue** (aucun gain), le
 * serveur la rejoue une seule fois avec une probabilité de
 * `games.mobile_second_chance_percent` % (10 % par défaut). Le second tirage
 * est définitif. Rien n'est débité deux fois : la première partie est
 * abandonnée avant tout mouvement de points.
 *
 * Effet sur une chance de gain p : p' = p + (1 − p) × b × p. Pour pile ou
 * face (p = 50 %) et b = 10 % : 52,5 %. Le retour théorique reste sous 100 %.
 *
 * Tout est décidé ici, côté serveur : l'application ne transmet aucune
 * probabilité. Seule l'authentification par session mobile — délivrée après
 * la connexion à trois facteurs — ouvre ce bonus ; il ne s'obtient ni par un
 * paramètre de requête ni par un jeton d'API personnel.
 */
final class MobileGameBonus
{
    /** Plafond de sécurité, quelle que soit la valeur saisie dans les réglages. */
    public const MAX_PERCENT = 50;

    /**
     * Jeux exclus : leur partie écrit en base avant le règlement (cagnotte
     * commune du jackpot) ou se joue en plusieurs coups (mines, tower).
     */
    public const EXCLUDED = [GameCatalog::JACKPOT, GameCatalog::MINES, GameCatalog::TOWER];

    public function __construct(private readonly SettingRepository $settings)
    {
    }

    /**
     * Probabilité, en pourcentage, qu'une partie perdue soit rejouée.
     */
    public function percent(): int
    {
        return max(0, min(self::MAX_PERCENT, $this->settings->integer('games.mobile_second_chance_percent', 10)));
    }

    public function appliesTo(string $game): bool
    {
        return !in_array($game, self::EXCLUDED, true);
    }

    /**
     * Tire au sort la seconde chance pour une partie perdue.
     */
    public function grantsSecondChance(int $percent): bool
    {
        return $percent > 0 && random_int(1, 100) <= $percent;
    }
}
