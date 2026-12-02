<?php

declare(strict_types=1);

use AtlasTorrent\Services\Games\GameService;

/**
 * Économie des mini-jeux : aucun jeu ne doit rendre plus qu'il ne coûte.
 *
 * Plusieurs barèmes rendaient plus de 100 % de la mise (dés sur le 7,
 * keno, lucky boxes, tournoi) : jouer en boucle créait des points à
 * l'infini. Ces calculs exacts, sans base ni hasard, protègent les barèmes
 * corrigés.
 */
return static function (TestRunner $test): void {
    $test->suite('Économie des mini-jeux');

    $plafond = 0.95;

    // Dés : chaque somme paie selon sa rareté (combinaisons sur 36).
    $combinaisons = [2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 7 => 6, 8 => 5, 9 => 4, 10 => 3, 11 => 2, 12 => 1];
    $pire = 0.0;

    foreach ($combinaisons as $somme => $facons) {
        $pire = max($pire, GameService::DICE_PAYOUTS[$somme] * $facons / 36);
    }

    $test->assert(sprintf('dés : pire somme à %.1f %% de retour', $pire * 100), $pire <= $plafond);

    // Keno : 5 numéros choisis, 20 tirés parmi 40 (loi hypergéométrique).
    $comb = static function (int $n, int $k): float {
        $r = 1.0;
        for ($i = 1; $i <= $k; $i++) {
            $r *= ($n - $k + $i) / $i;
        }

        return $r;
    };
    $keno = 0.0;

    for ($k = 0; $k <= 5; $k++) {
        $keno += $comb(20, $k) * $comb(20, 5 - $k) / $comb(40, 5) * GameService::KENO_PAYOUTS[$k];
    }

    $test->assert(sprintf('keno : %.1f %% de retour', $keno * 100), $keno <= $plafond);

    // Lucky boxes : 3 coffres sur 12, l'espérance est 3 × la moyenne.
    $boites = 3 * array_sum(GameService::LUCKY_BOXES) / count(GameService::LUCKY_BOXES);
    $test->assert(sprintf('lucky boxes : %.1f %% de retour', $boites * 100), $boites <= $plafond);

    // Tournoi : 5 épreuves à 50 %, loi binomiale.
    $tournoi = 0.0;

    for ($s = 0; $s <= 5; $s++) {
        $tournoi += $comb(5, $s) / 32 * GameService::TOURNAMENT_PAYOUTS[$s];
    }

    $test->assert(sprintf('tournoi : %.1f %% de retour', $tournoi * 100), $tournoi <= $plafond);
};
