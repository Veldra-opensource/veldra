<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

/**
 * Jeux de table : pile ou face, dés, roulette, higher/lower, sic bo et dice over/under.
 *
 * Consommé par `GameService`, qui fournit le règlement atomique
 * (`settle()`/`refus()`) et les dépendances de base.
 */
trait TableGames
{
    /**
     * Pile ou Face : 50% de chance de gagner. Gain 1,8× la mise.
     */
    private function coinflip(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));

        if (!in_array($choice, ['pile', 'face'], true)) {
            return $this->refus('Choisissez pile ou face.', $game);
        }

        $tirage = random_int(0, 1) === 0 ? 'pile' : 'face';
        $gagne = $tirage === $choice;
        $reward = $gagne ? (int) round($cost * 1.8) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Pile ou face : {$tirage} — gagné !" : "Pile ou face : {$tirage} — perdu.",
            ['side' => $tirage, 'choice' => $choice],
        );
    }
    /**
     * Gain des dés selon la somme visée : environ 0,92 × 36 ÷ combinaisons.
     *
     * Un gain unique de 7× pour toutes les sommes rendait le 7 (6 chances
     * sur 36) rentable : 7 × 6/36 = 117 % de retour, des points à l'infini.
     * Chaque somme rapporte désormais selon sa rareté, pour un retour de 92 %.
     */
    public const DICE_PAYOUTS = [
        2 => 33, 3 => 16.5, 4 => 11, 5 => 8.25, 6 => 6.6, 7 => 5.5,
        8 => 6.6, 9 => 8.25, 10 => 11, 11 => 16.5, 12 => 33,
    ];

    /**
     * Dés : deux dés de 1 à 6. Parier sur la somme (2-12), gain selon sa rareté.
     */
    private function dice(int $userId, string $game, int $cost, string $choice): array
    {
        $choix = (int) strtolower(trim($choice));

        if ($choix < 2 || $choix > 12) {
            return $this->refus('Choisissez une somme entre 2 et 12.', $game);
        }

        $die1 = random_int(1, 6);
        $die2 = random_int(1, 6);
        $somme = $die1 + $die2;
        $gagne = $somme === $choix;
        $reward = $gagne ? (int) floor($cost * self::DICE_PAYOUTS[$choix]) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Dés : {$die1} + {$die2} = {$somme} — gagné !" : "Dés : {$die1} + {$die2} = {$somme} — perdu.",
            ['die1' => $die1, 'die2' => $die2, 'sum' => $somme, 'choice' => $choix],
        );
    }
    /**
     * Roulette européenne : 37 cases (0-36). Le membre parie sur une couleur
     * (rouge, noir, vert) ou sur un numéro précis (num:XX).
     *
     * Rouge/Noir paient 1,8× (18/37 ≈ 48,6 %). Vert paie 8× (1/37 ≈ 2,7 %).
     * Numéro exact paie 35× (1/37 ≈ 2,7 %).
     */
    private function roulette(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));

        // Pari sur un numéro précis : num:XX (0-36)
        if (preg_match('/^num:(\d{1,2})$/', $choice, $m)) {
            $numChoix = (int) $m[1];

            if ($numChoix < 0 || $numChoix > 36) {
                return $this->refus('Numéro invalide (0-36).', $game);
            }

            $case = random_int(0, 36);
            $couleur = $this->rouletteColor($case);
            $gagne = $case === $numChoix;
            $reward = $gagne ? (int) round($cost * 35) : 0;

            return $this->settle(
                $userId, $game, $cost, $reward, $gagne,
                $gagne
                    ? "Roulette : {$couleur} (case {$case}) — numéro gagnant ×35 !"
                    : "Roulette : {$couleur} (case {$case}) — perdu (misé sur {$numChoix}).",
                ['slot' => $case, 'color' => $couleur, 'choice' => $choice, 'num_bet' => $numChoix],
            );
        }

        if (!in_array($choice, ['rouge', 'noir', 'vert'], true)) {
            return $this->refus('Choisissez rouge, noir, vert ou un numéro (0-36).', $game);
        }

        $case = random_int(0, 36);
        $couleur = $this->rouletteColor($case);

        $gagne = $couleur === $choice;
        $reward = 0;

        if ($gagne) {
            $reward = $choice === 'vert' ? (int) round($cost * 8) : (int) round($cost * 1.8);
        }

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Roulette : {$couleur} (case {$case}) — gagné !" : "Roulette : {$couleur} (case {$case}) — perdu.",
            ['slot' => $case, 'color' => $couleur, 'choice' => $choice],
        );
    }
    /**
     * Retourne la couleur d'une case de roulette européenne.
     */
    private function rouletteColor(int $case): string
    {
        if ($case === 0) {
            return 'vert';
        }

        return in_array($case, self::ROULETTE_REDS, true) ? 'rouge' : 'noir';
    }
    /**
     * Higher / Lower : une carte (1-100) est montrée. Le membre parie si la
     * prochaine sera plus haute ou plus basse. Bonne réponse = gain 1,8×.
     */
    private function higherLower(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));

        if (!in_array($choice, ['higher', 'lower'], true)) {
            return $this->refus('Choisissez higher (plus haut) ou lower (plus bas).', $game);
        }

        $card1 = random_int(1, 100);
        $card2 = random_int(1, 100);

        // Égalité = rejouer (très rare)
        while ($card2 === $card1) {
            $card2 = random_int(1, 100);
        }

        $gagne = $choice === 'higher' ? $card2 > $card1 : $card2 < $card1;
        $reward = $gagne ? (int) round($cost * 1.8) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne
                ? "Higher/Lower : {$card1} → {$card2} — gagné !"
                : "Higher/Lower : {$card1} → {$card2} — perdu.",
            ['card1' => $card1, 'card2' => $card2, 'choice' => $choice],
        );
    }
    /**
     * Sic Bo : 3 dés. Paris : small (4-10, ×1.8), big (11-17, ×1.8),
     * triple (×30), specific_triple:N (×150), specific_double:N (×10).
     */
    private function sicBo(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));
        $d1 = random_int(1, 6);
        $d2 = random_int(1, 6);
        $d3 = random_int(1, 6);
        $sum = $d1 + $d2 + $d3;
        $isTriple = $d1 === $d2 && $d2 === $d3;
        $isDouble = $d1 === $d2 || $d2 === $d3 || $d1 === $d3;

        $gagne = false;
        $multiplier = 0;

        if ($choice === 'small') {
            $gagne = $sum >= 4 && $sum <= 10 && !$isTriple;
            $multiplier = 1.8;
        } elseif ($choice === 'big') {
            $gagne = $sum >= 11 && $sum <= 17 && !$isTriple;
            $multiplier = 1.8;
        } elseif ($choice === 'triple') {
            $gagne = $isTriple;
            $multiplier = 30;
        } elseif (preg_match('/^specific_triple:(\d)$/', $choice, $m)) {
            $n = (int) $m[1];
            $gagne = $isTriple && $d1 === $n;
            $multiplier = 150;
        } elseif (preg_match('/^specific_double:(\d)$/', $choice, $m)) {
            $n = (int) $m[1];
            $counts = array_count_values([$d1, $d2, $d3]);
            $gagne = ($counts[$n] ?? 0) >= 2;
            $multiplier = 10;
        } else {
            return $this->refus('Pari invalide : small, big, triple, specific_triple:N, specific_double:N.', $game);
        }

        $reward = $gagne ? (int) round($cost * $multiplier) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Sic Bo : {$d1}+{$d2}+{$d3}={$sum} — gagné ×{$multiplier} !" : "Sic Bo : {$d1}+{$d2}+{$d3}={$sum} — perdu.",
            ['dice' => [$d1, $d2, $d3], 'sum' => $sum, 'is_triple' => $isTriple, 'choice' => $choice],
        );
    }
    /**
     * Dice Over/Under : le membre choisit un seuil (2-98) et parie over ou under.
     * Le multiplicateur est 99 / probabilité.
     */
    private function diceOu(int $userId, string $game, int $cost, string $choice): array
    {
        if (!preg_match('/^(over|under):(\d{1,2})$/', strtolower(trim($choice)), $m)) {
            return $this->refus('Format : over:NN ou under:NN (2-98).', $game);
        }

        $side = $m[1];
        $threshold = (int) $m[2];

        if ($threshold < 2 || $threshold > 98) {
            return $this->refus('Seuil entre 2 et 98.', $game);
        }

        $roll = mt_rand(0, 10000) / 100; // 0.00 à 100.00

        if ($side === 'over') {
            $gagne = $roll >= $threshold;
            $winChance = (100 - $threshold) / 100;
        } else {
            $gagne = $roll <= $threshold;
            $winChance = $threshold / 100;
        }

        // 0,95 et arrondi à l'inférieur : avec 0,99 et un arrondi au plus
        // proche, le pari à 50 % rendait plus qu'il ne coûtait (bornes
        // incluses et centimes arrondis vers le haut).
        $multiplier = floor(0.95 / max(0.01, $winChance) * 100) / 100;
        $reward = $gagne ? (int) floor($cost * $multiplier) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Dice O/U : tirage {$roll} — gagné ×{$multiplier} !" : "Dice O/U : tirage {$roll} — perdu.",
            ['roll' => $roll, 'threshold' => $threshold, 'side' => $side, 'multiplier' => $multiplier, 'win' => $gagne],
        );
    }
}
