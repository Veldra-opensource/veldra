<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

use AtlasTorrent\Repositories\SettingRepository;

/**
 * Bonus de chance des parties jouées depuis l'application mobile.
 *
 * Règle, volontairement simple et publique : quand une partie instantanée
 * jouée depuis l'application est **entièrement perdue** (aucun gain), le
 * serveur la rejoue une seule fois avec une probabilité b. Le second tirage
 * est définitif. Rien n'est débité deux fois : la première partie est
 * abandonnée avant tout mouvement de points.
 *
 * Effet sur une chance de gain p : p' = p + (1 − p) × b × p.
 *
 * Garde-fou économique : le retour théorique (RTP) d'un jeu avec seconde
 * chance vaut au plus RTP × (1 + b). Pour qu'aucun jeu ne devienne rentable
 * en jouant depuis le téléphone, b est plafonné jeu par jeu de sorte que
 * RTP_max × (1 + b) ≤ 97 %. Seuls les jeux listés dans WORST_RTP reçoivent le
 * bonus ; les autres (multiplicateur choisi par le joueur, cagnotte commune,
 * parties en plusieurs coups, RTP déjà proche de 100 %) en sont exclus.
 *
 * Tout est décidé ici, côté serveur : l'application ne transmet aucune
 * probabilité. Seule l'authentification par session mobile ouvre ce bonus.
 */
final class MobileGameBonus
{
    /** Plafond général, quelle que soit la valeur saisie dans les réglages. */
    public const MAX_PERCENT = 50;

    /** Retour théorique à ne jamais dépasser, bonus compris. */
    public const RTP_CEILING = 0.97;

    /**
     * RTP du pire choix possible de chaque jeu éligible, arrondi vers le haut.
     *
     * Mesuré sur 20 000 parties par choix avec les gains du site (déc. 2026),
     * marge d'un point ajoutée. À remesurer si les gains d'un jeu changent.
     *
     * @var array<string, float>
     */
    public const WORST_RTP = [
        GameCatalog::COINFLIP => 0.92,
        GameCatalog::SLOTS => 0.33,
        GameCatalog::BLACKJACK => 0.65,
        GameCatalog::HIGHER_LOWER => 0.92,
        GameCatalog::VIDEO_POKER => 0.38,
        GameCatalog::BACCARAT => 0.92,
        GameCatalog::SIC_BO => 0.89,
        GameCatalog::DRAGON_TIGER => 0.91,
        GameCatalog::RPS => 0.95,
        GameCatalog::BINGO => 0.19,
        GameCatalog::BATTLE => 0.95,
    ];

    public function __construct(private readonly SettingRepository $settings)
    {
    }

    /**
     * Probabilité réglée (en %) qu'une partie perdue soit rejouée.
     */
    public function percent(): int
    {
        return max(0, min(self::MAX_PERCENT, $this->settings->integer('games.mobile_second_chance_percent', 10)));
    }

    /**
     * Probabilité effective (en %) pour un jeu, après le garde-fou de RTP.
     */
    public function percentFor(string $game): int
    {
        $rtp = self::WORST_RTP[$game] ?? null;

        if ($rtp === null) {
            return 0;
        }

        $plafond = (int) floor((self::RTP_CEILING / $rtp - 1) * 100);

        return max(0, min($this->percent(), $plafond));
    }

    /**
     * Probabilité effective de chaque jeu éligible, pour l'affichage.
     *
     * @return array<string, int>
     */
    public function table(): array
    {
        $table = [];

        foreach (array_keys(self::WORST_RTP) as $game) {
            $table[$game] = $this->percentFor($game);
        }

        return $table;
    }

    /**
     * Tire au sort la seconde chance pour une partie perdue.
     */
    public function grantsSecondChance(int $percent): bool
    {
        return $percent > 0 && random_int(1, 100) <= $percent;
    }
}
