<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

/**
 * Jeux de multiplicateur : crash, limbo et wheel of fortune.
 *
 * Consommé par `GameService`, qui fournit le règlement atomique
 * (`settle()`/`refus()`) et les dépendances de base.
 */
trait CurveGames
{
    /**
     * Crash : un multiplicateur monte. Le membre choisit un multiplicateur
     * cible (1,5× à 10×). Si le crash se produit avant la cible, perdu.
     * Sinon, gain = mise × cible.
     *
     * Le crash suit une distribution exponentielle : P(crash ≤ x) = 1 - 1/x.
     * Le RTP est donc de 97 % pour un gain à multiplicateur exact.
     */
    private function crash(int $userId, string $game, int $cost, string $choice): array
    {
        $target = (float) strtolower(trim($choice));

        if ($target < 1.5 || $target > 10.0) {
            return $this->refus('Choisissez un multiplicateur entre 1,5 et 10.', $game);
        }

        // Tirer le point de crash : P(crash ≤ x) = 1 - 1/x
        // On tire u ~ Uniform(0,1), crash = 1 / (1 - u).
        // Pour un RTP de 97 %, on ajuste : crash = 0.97 / (1 - u).
        $u = mt_rand() / mt_getrandmax();
        $crashPoint = 0.97 / (1 - $u);

        // Arrondir à 2 décimales
        $crashPoint = round($crashPoint, 2);

        if ($crashPoint >= $target) {
            $reward = (int) round($cost * $target);

            return $this->settle(
                $userId, $game, $cost, $reward, true,
                "Crash : cible ×{$target} atteinte (crash à ×{$crashPoint}) — gagné !",
                ['crash_point' => $crashPoint, 'target' => $target, 'win' => true],
            );
        }

        return $this->settle(
            $userId, $game, $cost, 0, false,
            "Crash : crash à ×{$crashPoint} avant la cible ×{$target} — perdu.",
            ['crash_point' => $crashPoint, 'target' => $target, 'win' => false],
        );
    }
    /**
     * Wheel of Fortune : 8 segments de tailles inégales.
     * Multiplicateurs : [0, 1, 1.5, 2, 0, 1, 1.5, 3].
     * Le 0 = perdu. Les autres multiplient la mise.
     */
    private function wheel(int $userId, string $game, int $cost): array
    {
        // ×2,5 au lieu de ×3 sur le dernier segment : retour de 94 % au lieu de 97 %.
        $multipliers = [0, 1, 1.5, 2, 0, 1, 1.5, 2.5];

        // Pondération : les petits multiplicateurs sont plus probables
        $weights = [3, 2, 2, 1.5, 3, 2, 2, 1];
        $totalWeight = array_sum($weights);

        $r = mt_rand() / mt_getrandmax() * $totalWeight;
        $cumulative = 0;
        $segment = 0;

        for ($i = 0; $i < 8; $i++) {
            $cumulative += $weights[$i];
            if ($r <= $cumulative) {
                $segment = $i;
                break;
            }
        }

        $multiplier = $multipliers[$segment];
        $reward = (int) round($cost * $multiplier);
        $gagne = $reward > 0;

        $message = $gagne
            ? "Wheel : segment {$segment} — ×{$multiplier} !"
            : "Wheel : segment {$segment} — perdu.";

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne, $message,
            ['segment' => $segment, 'multiplier' => $multiplier],
        );
    }
    /**
     * Limbo : le membre choisit un multiplicateur cible (1,1× à 100×).
     * Un nombre est tiré. S'il est ≥ la cible, gain = mise × cible.
     * P(win) = 97 / target. RTP = 97 %.
     */
    private function limbo(int $userId, string $game, int $cost, string $choice): array
    {
        $target = (float) strtolower(trim($choice));

        if ($target < 1.1 || $target > 100.0) {
            return $this->refus('Choisissez un multiplicateur entre 1,1 et 100.', $game);
        }

        $u = mt_rand() / mt_getrandmax();

        // Le multiplicateur affiché doit rester ≥ 1 : un « tirage ×0,97 »
        // n'aurait aucun sens face à une cible choisie entre 1,1 et 100.
        $roll = max(1.0, round(0.97 / max(0.001, $u), 2));

        $gagne = $roll >= $target;
        $reward = $gagne ? (int) round($cost * $target) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Limbo : tirage ×{$roll} ≥ cible ×{$target} — gagné !" : "Limbo : tirage ×{$roll} < cible ×{$target} — perdu.",
            ['roll' => $roll, 'target' => $target, 'win' => $gagne],
        );
    }
}
