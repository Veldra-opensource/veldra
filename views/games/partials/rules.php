<?php

declare(strict_types=1);

/**
 * Encart des règles et gains d'un mini-jeu (« Libellé:valeur|… »).
 *
 * @var string $id
 * @var int $cost
 */

$regles = match ($id) {
    'coinflip' => "Coût:{$cost}|Gain:1,8× (" . (int) round($cost * 1.8) . " pts)|Chance:50 %",
    'dice' => "Coût:{$cost}|Somme 7:5,5× (1 chance sur 6)|Sommes 6 et 8:6,6×|Sommes 2 et 12:33×",
    'roulette' => "Coût:{$cost}|Rouge/Noir:1,8× (" . (int) round($cost * 1.8) . " pts)|Vert:8× (" . ($cost * 8) . " pts)|Numéro:35× (" . ($cost * 35) . " pts)",
    'slots' => "Coût:{$cost}|3 identiques:6× (" . ($cost * 6) . " pts)|2 identiques:0,3× (" . (int) round($cost * 0.3) . " pts)",
    'mines' => "Coût:{$cost}|Niveau 1:5×5, 3 mines, ×1,12/case|Niveau 2:6×6, 6 mines, ×1,15/case|Niveau 3:7×7, 10 mines, ×1,20/case",
    'crash' => "Coût:{$cost}|Cible:1,5× à 10×|RTP:97 %",
    'plinko' => "Coût:{$cost}|Bords:×5|Centre:×0,2",
    'scratch' => "Coût:{$cost}|3 symboles:4,5× (" . (int) floor($cost * 4.5) . " pts)|Grille:3×3",
    'blackjack' => "Coût:{$cost}|Gain:2× (" . ($cost * 2) . " pts)|Croupier:tire à 17",
    'wheel' => "Coût:{$cost}|Max:×2,5|Perdu:×0",
    'higher_lower' => "Coût:{$cost}|Gain:1,8× (" . (int) round($cost * 1.8) . " pts)|Cartes:1-100",
    'keno' => "Coût:{$cost}|5/5:×10|4/5:×2,5|3/5:×1",
    'lucky_boxes' => "Coût:{$cost}|Max:×2 par coffre|Coffres:3 tirés sur 12, 7 vides",
    'video_poker' => "Coût:{$cost}|Quinte flush royale:100×|Quinte flush:50×|Carré:25×|Full:10×|Couleur:7×|Quinte:5×|Brelan:3×|Double paire:2×|Paires valets+:1,5×",
    'baccarat' => "Coût:{$cost}|Joueur:1,95×|Banque:1,95×|Égalité:8×",
    'sic_bo' => "Coût:{$cost}|Petit/Grand:1,8×|Triple:30×|Triple précis:150×|Double précis:10×",
    'dragon_tiger' => "Coût:{$cost}|Dragon:1,95×|Tigre:1,95×|Égalité:8×",
    'limbo' => "Coût:{$cost}|Cible:1,1 à 100×|RTP:97 %",
    'tower' => "Coût:{$cost}|Niveau 1:3 tuiles, ×1,25/étage|Niveau 2:4 tuiles, ×1,40/étage|Niveau 3:5 tuiles, ×1,60/étage|Étages:8",
    'dice_ou' => "Coût:{$cost}|Plus/Moins:2 à 98|Gain:0,95 / probabilité",
    'rps' => "Coût:{$cost}|Victoire:1,8×|Égalité:remboursé",
    'memory' => "Coût:{$cost}|Paires:6|Tentatives:6 à 15|Gain:×1,85 à ×0",
    'bingo' => "Coût:{$cost}|Carte:5×5|Numéros tirés:30|Gain:×10 à ×1,5",
    'coin_pusher' => "Coût:{$cost}|Pièces:10 × 30 %|Vague bonus:10 %|Gain:pièces × 0,26",
    'jackpot' => "Coût:{$cost}|Pot progressif|Chance:2 %|80 % de la mise au pot",
    'battle' => "Coût:{$cost}|Lancé joueur > bot|Gain:1,9×",
    'tournament' => "Coût:{$cost}|Épreuves:5 × 50 %|Gain:5/5 ×5, 4/5 ×2, 3/5 ×1, 2/5 ×0,5",
    default => "Coût:{$cost}",
};

echo '<div class="games__rules">';
foreach (explode('|', $regles) as $item) {
    [$label, $value] = explode(':', $item, 2);
    echo '<div class="games__rules-item">';
    echo '<span class="games__rules-label">' . e($label) . '</span>';
    echo '<span class="games__rules-value">' . e($value) . '</span>';
    echo '</div>';
}
echo '</div>';
