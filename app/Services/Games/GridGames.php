<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

/**
 * Jeux de grille : machine à sous, plinko, scratch, keno, lucky boxes, memory et bingo.
 *
 * Consommé par `GameService`, qui fournit le règlement atomique
 * (`settle()`/`refus()`) et les dépendances de base.
 */
trait GridGames
{
    /** Gain du keno selon le nombre de numéros trouvés (0 à 5). */
    public const KENO_PAYOUTS = [0, 0, 0, 1, 2.5, 10];

    /** Contenu des 12 coffres de Lucky Boxes. */
    public const LUCKY_BOXES = [0, 0, 0, 0, 0, 0, 0, 0.2, 0.3, 0.5, 0.7, 2];

    /**
     * Machine à sous : 3 rouleaux × 6 symboles.
     * 3 identiques : 6×. 2 identiques : 0,3×.
     */
    private function slots(int $userId, string $game, int $cost): array
    {
        $symboles = ['cherry', 'lemon', 'bell', 'star', 'diamond', 'seven'];

        $i1 = random_int(0, 5);
        $i2 = random_int(0, 5);
        $i3 = random_int(0, 5);

        $reward = 0;
        $gagne = false;
        $message = "Machine à sous — ";

        if ($i1 === $i2 && $i2 === $i3) {
            $reward = (int) round($cost * 6);
            $gagne = true;
            $message .= 'trois symboles identiques — gros lot !';
        } elseif ($i1 === $i2 || $i2 === $i3 || $i1 === $i3) {
            $reward = (int) round($cost * 0.3);
            $gagne = true;
            $message .= 'deux symboles identiques — petit gain.';
        } else {
            $message .= 'aucun symbole identique — perdu.';
        }

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne, $message,
            ['reels' => [$i1, $i2, $i3], 'symbols' => $symboles],
        );
    }
    /**
     * Plinko : une bille tombe à travers 12 rangées de clous. À chaque
     * clou, elle va à gauche ou à droite (50/50). Elle atterrit dans une
     * des 13 cases en bas, avec des multiplicateurs centrés.
     *
     * Les multiplicateurs : [5, 2, 1, 0,5, 0,3, 0,2, 0,3, 0,5, 1, 2, 5].
     * Les cases centrales sont les plus probables mais paient peu.
     */
    private function plinko(int $userId, string $game, int $cost): array
    {
        $multipliers = [5, 2, 1, 0.5, 0.3, 0.2, 0.3, 0.5, 1, 2, 5];
        // 11 cases (10 rangées → 11 positions possibles)
        // En fait avec 10 rangées, on a 11 positions (0 à 10 droites)

        $position = 0; // nombre de "droite"

        for ($i = 0; $i < 10; $i++) {
            if (random_int(0, 1) === 1) {
                $position++;
            }
        }

        $multiplier = $multipliers[$position] ?? 0.2;
        $reward = (int) round($cost * $multiplier);
        $gagne = $reward > $cost;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            "Plinko : case " . ($position + 1) . " — ×{$multiplier}.",
            ['position' => $position, 'multiplier' => $multiplier, 'path' => $position],
        );
    }
    /**
     * Scratch Card : grille 3×3. 9 symboles tirés parmi 6. Si 3 symboles
     * identiques apparaissent (sur une ligne, colonne ou diagonale), gain.
     *
     * Simplifié : on tire 9 symboles, on vérifie les 8 lignes gagnantes.
     * Gain : 5× la mise si 3 identiques.
     */
    private function scratch(int $userId, string $game, int $cost): array
    {
        $symboles = ['💎', '7', '🔔', '⭐', '🍒', '🍋'];

        // Tirer 9 symboles
        $grid = [];
        for ($i = 0; $i < 9; $i++) {
            $grid[$i] = random_int(0, 5);
        }

        // Lignes gagnantes : 3 lignes, 3 colonnes, 2 diagonales
        $lines = [
            [0, 1, 2], [3, 4, 5], [6, 7, 8], // lignes
            [0, 3, 6], [1, 4, 7], [2, 5, 8], // colonnes
            [0, 4, 8], [2, 4, 6],            // diagonales
        ];

        $winLine = null;
        foreach ($lines as $line) {
            if ($grid[$line[0]] === $grid[$line[1]] && $grid[$line[1]] === $grid[$line[2]]) {
                $winLine = $line;
                break;
            }
        }

        $reward = 0;
        $gagne = false;
        $message = "Scratch : ";

        if ($winLine !== null) {
            $reward = (int) floor($cost * 4.5);
            $gagne = true;
            $sym = $symboles[$grid[$winLine[0]]];
            $message .= "3× {$sym} — gagné !";
        } else {
            $message .= 'aucune ligne gagnante — perdu.';
        }

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne, $message,
            ['grid' => $grid, 'symbols' => $symboles, 'win_line' => $winLine],
        );
    }
    /**
     * Keno : le membre choisit 5 numéros parmi 40 (séparés par des virgules).
     * 20 numéros sont tirés. Gain selon le nombre de correspondances.
     *
     * 0-2/5 : 0×, 3/5 : 1×, 4/5 : 2,5×, 5/5 : 10× — retour de 93 %.
     *
     * Avec 20 numéros tirés sur 40, chaque numéro sort une fois sur deux :
     * l'ancien barème (0,5× dès 2/5, 50× à 5/5) rendait 3,4 fois la mise.
     */
    private function keno(int $userId, string $game, int $cost, string $choice): array
    {
        $parts = array_filter(array_map('intval', explode(',', $choice)));
        $picks = array_slice(array_unique($parts), 0, 5);

        if (count($picks) < 5) {
            return $this->refus('Choisissez 5 numéros entre 1 et 40.', $game);
        }

        foreach ($picks as $p) {
            if ($p < 1 || $p > 40) {
                return $this->refus('Les numéros doivent être entre 1 et 40.', $game);
            }
        }

        // Tirer 20 numéros parmi 40
        $pool = range(1, 40);
        shuffle($pool);
        $drawn = array_slice($pool, 0, 20);
        $drawnSet = array_flip($drawn);

        $matches = 0;
        foreach ($picks as $p) {
            if (isset($drawnSet[$p])) {
                $matches++;
            }
        }

        $multiplier = self::KENO_PAYOUTS[$matches] ?? 0;
        $reward = (int) round($cost * $multiplier);
        $gagne = $reward > 0;

        $message = $gagne
            ? "Keno : {$matches}/5 — ×{$multiplier} !"
            : "Keno : {$matches}/5 — perdu.";

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne, $message,
            ['picks' => $picks, 'drawn' => $drawn, 'matches' => $matches, 'multiplier' => $multiplier],
        );
    }
    /**
     * Lucky Boxes : 3 coffres parmi 12 s'ouvrent. Chaque coffre contient
     * soit des points, soit rien. Multiplicateurs possibles : sept coffres
     * vides, puis 0,2, 0,3, 0,5, 0,7 et 2 — retour de 92 %.
     *
     * L'ancien contenu (somme moyenne ×6) rendait six fois la mise.
     *
     * On tire 3 coffres au hasard (sans remise), on somme les multiplicateurs.
     */
    private function luckyBoxes(int $userId, string $game, int $cost): array
    {
        $allMultipliers = self::LUCKY_BOXES;

        // Tirer 3 coffres sans remise
        $indices = range(0, 11);
        shuffle($indices);
        $chosen = array_slice($indices, 0, 3);

        $totalMultiplier = 0;
        $boxResults = [];

        foreach ($chosen as $idx) {
            $m = $allMultipliers[$idx];
            $boxResults[] = $m;
            $totalMultiplier += $m;
        }

        $reward = (int) round($cost * $totalMultiplier);
        $gagne = $reward > 0;

        $message = $gagne
            ? "Lucky Boxes : ×" . implode(' + ×', array_map(fn ($m) => (string) $m, $boxResults)) . " = ×{$totalMultiplier} !"
            : "Lucky Boxes : 3 coffres vides — perdu.";

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne, $message,
            ['boxes' => $boxResults, 'total_multiplier' => $totalMultiplier],
        );
    }
    /**
     * Memory : 6 paires de cartes (12 cartes). Le serveur tire les positions.
     * Le membre a 15 tentatives max. Moins de tentatives = plus de gain.
     * Gain = cost × (15 - tentatives) / 15 × 3 (si toutes les paires trouvées).
     * Simplifié : le serveur simule la partie en tirant un nombre de tentatives.
     */
    private function memory(int $userId, string $game, int $cost): array
    {
        // 6 paires parmi 8 symboles possibles
        $symbols = range(1, 8);
        shuffle($symbols);
        $pairs = array_slice($symbols, 0, 6);
        $cards = [];
        foreach ($pairs as $p) {
            $cards[] = $p;
            $cards[] = $p;
        }
        shuffle($cards);

        // Simuler : le joueur a entre 6 (parfait) et 15 tentatives
        // Plus il a de chance, moins il utilise de tentatives
        $minAttempts = 6;
        $maxAttempts = 15;
        $attempts = random_int($minAttempts, $maxAttempts);

        // Toutes les paires sont toujours trouvées (le jeu garantit la complétion)
        $allFound = $attempts <= $maxAttempts;

        // Multiplicateur : 6 tentatives = ×1,85, 15 tentatives = ×0. Avant,
        // il ne descendait jamais sous ×1 : chaque partie était gagnante
        // (retour moyen ×2). Désormais le retour moyen est de 92,5 %.
        $multiplier = round(1.85 * ($maxAttempts - $attempts) / ($maxAttempts - $minAttempts), 2);

        $reward = (int) floor($cost * $multiplier);
        $gagne = $reward > $cost;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            "Memory : {$attempts} tentatives pour 6 paires — ×{$multiplier} !",
            ['cards' => $cards, 'pairs' => $pairs, 'attempts' => $attempts, 'multiplier' => $multiplier],
        );
    }
    /**
     * Bingo : grille 5×5 avec 24 numéros + centre libre. 30 numéros tirés.
     * Si une ligne est complétée, gain selon le nombre de tirages nécessaires.
     */
    private function bingo(int $userId, string $game, int $cost): array
    {
        // Générer une carte 5×5 (colonnes B-I-N-G-O)
        $card = [];
        $ranges = [[1,15],[16,30],[31,45],[46,60],[61,75]];
        for ($col = 0; $col < 5; $col++) {
            $nums = range($ranges[$col][0], $ranges[$col][1]);
            shuffle($nums);
            for ($row = 0; $row < 5; $row++) {
                if ($col === 2 && $row === 2) {
                    $card[$row][$col] = 0; // centre libre
                } else {
                    $card[$row][$col] = $nums[$row];
                }
            }
        }

        // Tirer 30 numéros
        $allNums = range(1, 75);
        shuffle($allNums);
        $drawn = array_slice($allNums, 0, 30);
        $drawnSet = array_flip($drawn);

        // Vérifier les lignes
        $bingoRow = -1;
        $bingoDraws = 0;

        for ($row = 0; $row < 5; $row++) {
            $complete = true;
            $maxDraw = 0;
            for ($col = 0; $col < 5; $col++) {
                $num = $card[$row][$col];
                if ($num === 0) continue; // centre libre
                $drawIdx = array_search($num, $drawn, true);
                if ($drawIdx === false) {
                    $complete = false;
                    break;
                }
                $maxDraw = max($maxDraw, $drawIdx + 1);
            }
            if ($complete) {
                if ($bingoRow === -1 || $maxDraw < $bingoDraws) {
                    $bingoRow = $row;
                    $bingoDraws = $maxDraw;
                }
            }
        }

        $gagne = $bingoRow >= 0;
        $multiplier = 0;

        if ($gagne) {
            // Moins de tirages = plus de gain. 5 tirages = ×10, 30 tirages = ×1.5
            $multiplier = round(10.0 - ($bingoDraws - 5) / 25 * 8.5, 2);
            $multiplier = max(1.5, $multiplier);
        }

        $reward = $gagne ? (int) round($cost * $multiplier) : 0;

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Bingo : ligne " . ($bingoRow + 1) . " en {$bingoDraws} tirages — ×{$multiplier} !" : "Bingo : aucune ligne complétée — perdu.",
            ['card' => $card, 'drawn' => $drawn, 'bingo_row' => $bingoRow, 'bingo_draws' => $bingoDraws, 'multiplier' => $multiplier],
        );
    }
}
