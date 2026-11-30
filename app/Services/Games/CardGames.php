<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

/**
 * Jeux de cartes : blackjack, video poker, baccarat et dragon tiger.
 *
 * Consommé par `GameService`, qui fournit le règlement atomique
 * (`settle()`/`refus()`) et les dépendances de base.
 */
trait CardGames
{
    /**
     * Blackjack simplifié : le membre reçoit 2 cartes, le croupier aussi.
     * Le membre demande (hit) ou reste (stand). Le croupier tire à ≥17.
     * Le plus proche de 21 sans dépasser gagne. Gain 2× la mise.
     *
     * Le choix est « hit » ou « stand ». Le serveur tire les cartes,
     * applique la stratégie du croupier, et compare.
     */
    private function blackjack(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));

        if (!in_array($choice, ['hit', 'stand'], true)) {
            return $this->refus('Choisissez hit (tirer) ou stand (rester).', $game);
        }

        // Tirer un paquet mélangé (simplifié : tirage aléatoire avec remise)
        $drawCard = static fn (): int => random_int(1, 10); // 1-10, as = 1 ou 11

        $playerHand = [$drawCard(), $drawCard()];
        $dealerHand = [$drawCard(), $drawCard()];

        // Si hit, tirer une carte supplémentaire
        if ($choice === 'hit') {
            $playerHand[] = $drawCard();
        }

        $playerTotal = array_sum($playerHand);
        $dealerTotal = array_sum($dealerHand);

        // As = 1 ou 11 : si le total dépasse 21 et qu'on a un as, compter 1
        if ($playerTotal > 21 && in_array(1, $playerHand, true)) {
            $playerTotal -= 10;
        }
        if ($dealerTotal > 21 && in_array(1, $dealerHand, true)) {
            $dealerTotal -= 10;
        }

        // Le croupier tire à < 17
        while ($dealerTotal < 17) {
            $dealerHand[] = $drawCard();
            $dealerTotal = array_sum($dealerHand);
            if ($dealerTotal > 21 && in_array(1, $dealerHand, true)) {
                $dealerTotal -= 10;
            }
        }

        $gagne = false;
        $reward = 0;
        $message = "Blackjack : vous {$playerTotal}, croupier {$dealerTotal} — ";

        if ($playerTotal > 21) {
            $message .= 'vous dépassez — perdu.';
        } elseif ($dealerTotal > 21) {
            $gagne = true;
            $message .= 'le croupier dépasse — gagné !';
        } elseif ($playerTotal > $dealerTotal) {
            $gagne = true;
            $message .= 'gagné !';
        } elseif ($playerTotal === $dealerTotal) {
            $message .= 'égalité — mise rendue.';
            // Égalité : on rembourse la mise
            $reward = $cost;
        } else {
            $message .= 'perdu.';
        }

        if ($gagne) {
            $reward = (int) round($cost * 2);
        }

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne, $message,
            ['player' => $playerHand, 'dealer' => $dealerHand, 'player_total' => $playerTotal, 'dealer_total' => $dealerTotal],
        );
    }
    /**
     * Video Poker : 5 cartes, le membre choisit lesquelles garder (format
     * keep:10110 où 1 = garder, 0 = relancer). Évaluation des mains de poker.
     *
     * Quinte flush royale ×100, Quinte flush ×50, Carré ×25, Full ×10,
     * Couleur ×7, Quinte ×5, Brelan ×3, Double paire ×2, Paire de valets+ ×1,5.
     */
    private function videoPoker(int $userId, string $game, int $cost, string $choice): array
    {
        // Tirer 5 cartes (valeurs 1-13, couleurs 0-3)
        $deck = [];
        for ($s = 0; $s < 4; $s++) {
            for ($v = 1; $v <= 13; $v++) {
                $deck[] = ['value' => $v, 'suit' => $s];
            }
        }
        shuffle($deck);
        $hand = array_slice($deck, 0, 5);

        // Déterminer quelles cartes garder
        // Format : keep:XXXXX (0 = jeter, 1 = garder). Un choix vide garde tout.
        $keep = [true, true, true, true, true]; // par défaut tout garder
        if ($choice !== '') {
            if (!preg_match('/^keep:([01]{5})$/', $choice, $m)) {
                return $this->refus('Format invalide : keep:XXXXX avec 0 ou 1.', $game);
            }
            for ($i = 0; $i < 5; $i++) {
                $keep[$i] = $m[1][$i] === '1';
            }
        }

        // Remplacer les cartes non gardées
        $drawIdx = 5;
        for ($i = 0; $i < 5; $i++) {
            if (!$keep[$i]) {
                $hand[$i] = $deck[$drawIdx++];
            }
        }

        // Évaluer la main
        $values = array_map(fn ($c) => $c['value'], $hand);
        $suits = array_map(fn ($c) => $c['suit'], $hand);
        sort($values);

        $counts = array_count_values($values);
        $countVals = array_values($counts);
        rsort($countVals);

        $isFlush = count(array_unique($suits)) === 1;
        $isStraight = $this->isStraight($values);
        $royal = $isStraight && $isFlush && $values[0] === 1 && $values[4] === 13;

        $multiplier = 0;
        $handName = '';

        if ($royal) {
            $multiplier = 100; $handName = 'Quinte flush royale';
        } elseif ($isStraight && $isFlush) {
            $multiplier = 50; $handName = 'Quinte flush';
        } elseif ($countVals[0] === 4) {
            $multiplier = 25; $handName = 'Carré';
        } elseif ($countVals[0] === 3 && $countVals[1] === 2) {
            $multiplier = 10; $handName = 'Full house';
        } elseif ($isFlush) {
            $multiplier = 7; $handName = 'Couleur';
        } elseif ($isStraight) {
            $multiplier = 5; $handName = 'Quinte';
        } elseif ($countVals[0] === 3) {
            $multiplier = 3; $handName = 'Brelan';
        } elseif ($countVals[0] === 2 && $countVals[1] === 2) {
            $multiplier = 2; $handName = 'Double paire';
        } elseif ($countVals[0] === 2) {
            // Paire de valets ou mieux
            $pairVal = 0;
            foreach ($counts as $v => $c) {
                if ($c === 2) $pairVal = $v;
            }
            if ($pairVal >= 11) {
                $multiplier = 1.5; $handName = 'Paire de ' . ($pairVal === 11 ? 'valets' : ($pairVal === 12 ? 'dames' : ($pairVal === 13 ? 'rois' : 'as')));
            } else {
                $handName = 'Paire faible';
            }
        } else {
            $handName = 'Carte haute';
        }

        $reward = (int) round($cost * $multiplier);
        $gagne = $reward > 0;

        $cardDisplay = array_map(fn ($c) => $c['value'] . '-' . $c['suit'], $hand);

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Video Poker : {$handName} — ×{$multiplier} !" : "Video Poker : {$handName} — perdu.",
            ['hand' => $cardDisplay, 'hand_name' => $handName, 'multiplier' => $multiplier, 'keep' => $keep],
        );
    }
    private function isStraight(array $values): bool
    {
        $unique = array_unique($values);
        if (count($unique) !== 5) return false;
        if ($unique[4] - $unique[0] === 4) return true;
        // As bas : A,2,3,4,5
        if ($unique === [1, 2, 3, 4, 5]) return true;
        return false;
    }
    /**
     * Baccarat : Joueur vs Banque. 2-3 cartes, le plus proche de 9 gagne.
     * Punto banco : le membre parie sur Joueur (×1.95), Banque (×1.95) ou Égalité (×8).
     */
    private function baccarat(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));

        if (!in_array($choice, ['joueur', 'banque', 'egalite'], true)) {
            return $this->refus('Choisissez joueur, banque ou égalité.', $game);
        }

        $deck = [];
        for ($s = 0; $s < 4; $s++) {
            for ($v = 1; $v <= 13; $v++) {
                $deck[] = $v;
            }
        }
        shuffle($deck);

        $cardVal = fn ($v) => min($v, 10);
        $total = fn (array $cards) => array_sum(array_map($cardVal, $cards)) % 10;

        $playerCards = [$deck[0], $deck[1]];
        $bankCards = [$deck[2], $deck[3]];
        $idx = 4;

        $playerTotal = $total($playerCards);
        $bankTotal = $total($bankCards);

        // Règles punto banco pour la 3ème carte
        // Joueur: stand si 6-7, draw si 0-5
        if ($playerTotal <= 5) {
            $playerCards[] = $deck[$idx++];
            $playerTotal = $total($playerCards);

            // Banque tire selon la 3ème carte du joueur
            $third = $cardVal($playerCards[2]);
            $bankDraw = match (true) {
                $bankTotal <= 2 => true,
                $bankTotal === 3 && $third !== 8 => true,
                $bankTotal === 4 && $third >= 2 && $third <= 7 => true,
                $bankTotal === 5 && $third >= 4 && $third <= 7 => true,
                $bankTotal === 6 && $third === 6 || $third === 7 => true,
                default => false,
            };
            if ($bankDraw) {
                $bankCards[] = $deck[$idx++];
                $bankTotal = $total($bankCards);
            }
        } elseif ($bankTotal <= 5) {
            $bankCards[] = $deck[$idx++];
            $bankTotal = $total($bankCards);
        }

        $gagne = false;
        $reward = 0;

        if ($playerTotal === $bankTotal) {
            $gagne = $choice === 'egalite';
            if ($gagne) $reward = (int) round($cost * 8);
        } elseif ($playerTotal > $bankTotal) {
            $gagne = $choice === 'joueur';
            if ($gagne) $reward = (int) round($cost * 1.95);
        } else {
            $gagne = $choice === 'banque';
            if ($gagne) $reward = (int) round($cost * 1.95);
        }

        $winner = $playerTotal > $bankTotal ? 'joueur' : ($bankTotal > $playerTotal ? 'banque' : 'egalite');

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Baccarat : {$winner} (J:{$playerTotal} B:{$bankTotal}) — gagné !" : "Baccarat : {$winner} (J:{$playerTotal} B:{$bankTotal}) — perdu.",
            ['player' => $playerCards, 'bank' => $bankCards, 'player_total' => $playerTotal, 'bank_total' => $bankTotal, 'winner' => $winner, 'choice' => $choice],
        );
    }
    /**
     * Dragon Tiger : 2 cartes tirées. La plus haute gagne.
     * Dragon/Tiger paient ×1.95, Égalité ×8.
     */
    private function dragonTiger(int $userId, string $game, int $cost, string $choice): array
    {
        $choice = strtolower(trim($choice));

        if (!in_array($choice, ['dragon', 'tiger', 'egalite'], true)) {
            return $this->refus('Choisissez dragon, tiger ou égalité.', $game);
        }

        $dragon = random_int(1, 13);
        $tiger = random_int(1, 13);

        $gagne = false;
        $reward = 0;

        if ($dragon === $tiger) {
            $gagne = $choice === 'egalite';
            if ($gagne) $reward = (int) round($cost * 8);
        } elseif ($dragon > $tiger) {
            $gagne = $choice === 'dragon';
            if ($gagne) $reward = (int) round($cost * 1.95);
        } else {
            $gagne = $choice === 'tiger';
            if ($gagne) $reward = (int) round($cost * 1.95);
        }

        $winner = $dragon > $tiger ? 'dragon' : ($tiger > $dragon ? 'tiger' : 'egalite');

        return $this->settle(
            $userId, $game, $cost, $reward, $gagne,
            $gagne ? "Dragon Tiger : {$winner} (D:{$dragon} T:{$tiger}) — gagné !" : "Dragon Tiger : {$winner} (D:{$dragon} T:{$tiger}) — perdu.",
            ['dragon' => $dragon, 'tiger' => $tiger, 'winner' => $winner, 'choice' => $choice],
        );
    }
}
