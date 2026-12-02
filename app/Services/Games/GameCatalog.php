<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

use AtlasTorrent\Repositories\SettingRepository;

/**
 * Catalogue des mini-jeux et de leurs tarifs.
 *
 * Séparé du service de jeu : décrire ce qui est jouable et exécuter une partie
 * sont deux responsabilités. Les coûts viennent des réglages d'administration
 * — aucun montant n'est figé dans le code.
 */
final class GameCatalog
{
    // --- Jeux originaux (4) ---
    public const COINFLIP = 'coinflip';
    public const DICE = 'dice';
    public const ROULETTE = 'roulette';
    public const SLOTS = 'slots';

    // --- Deuxième vague (9) ---
    public const MINES = 'mines';
    public const CRASH = 'crash';
    public const PLINKO = 'plinko';
    public const SCRATCH = 'scratch';
    public const BLACKJACK = 'blackjack';
    public const WHEEL = 'wheel';
    public const HIGHER_LOWER = 'higher_lower';
    public const KENO = 'keno';
    public const LUCKY_BOXES = 'lucky_boxes';

    // --- Troisième vague (14) ---
    public const VIDEO_POKER = 'video_poker';
    public const BACCARAT = 'baccarat';
    public const SIC_BO = 'sic_bo';
    public const DRAGON_TIGER = 'dragon_tiger';
    public const LIMBO = 'limbo';
    public const TOWER = 'tower';
    public const DICE_OU = 'dice_ou';
    public const RPS = 'rps';
    public const MEMORY = 'memory';
    public const BINGO = 'bingo';
    public const COIN_PUSHER = 'coin_pusher';
    public const JACKPOT = 'jackpot';
    public const BATTLE = 'battle';
    public const TOURNAMENT = 'tournament';

    // --- Catégories d'affichage ---
    public const CAT_DICE = 'dice';
    public const CAT_CARDS = 'cards';
    public const CAT_CASINO = 'casino';
    public const CAT_MULTIPLIER = 'multiplier';
    public const CAT_ARCADE = 'arcade';
    public const CAT_JACKPOT = 'jackpot';

    /** Libellés des catégories, dans l'ordre d'affichage. */
    public const CATEGORIES = [
        self::CAT_DICE => 'Dés & Lancer',
        self::CAT_CARDS => 'Cartes',
        self::CAT_CASINO => 'Casino',
        self::CAT_MULTIPLIER => 'Multiplicateurs',
        self::CAT_ARCADE => 'Arcade',
        self::CAT_JACKPOT => 'Jackpots & Tournois',
    ];

    public function __construct(private readonly SettingRepository $settings)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->boolean('games.enabled', true);
    }

    public function coinflipCost(): int
    {
        return max(1, $this->settings->integer('games.coinflip_cost', 10));
    }

    public function diceCost(): int
    {
        return max(1, $this->settings->integer('games.dice_cost', 20));
    }

    public function rouletteCost(): int
    {
        return max(1, $this->settings->integer('games.roulette_cost', 25));
    }

    public function slotsCost(): int
    {
        return max(1, $this->settings->integer('games.slots_cost', 15));
    }

    public function minesCost(): int
    {
        return max(1, $this->settings->integer('games.mines_cost', 30));
    }

    public function crashCost(): int
    {
        return max(1, $this->settings->integer('games.crash_cost', 20));
    }

    public function plinkoCost(): int
    {
        return max(1, $this->settings->integer('games.plinko_cost', 15));
    }

    public function scratchCost(): int
    {
        return max(1, $this->settings->integer('games.scratch_cost', 20));
    }

    public function blackjackCost(): int
    {
        return max(1, $this->settings->integer('games.blackjack_cost', 30));
    }

    public function wheelCost(): int
    {
        return max(1, $this->settings->integer('games.wheel_cost', 25));
    }

    public function higherLowerCost(): int
    {
        return max(1, $this->settings->integer('games.higher_lower_cost', 15));
    }

    public function kenoCost(): int
    {
        return max(1, $this->settings->integer('games.keno_cost', 20));
    }

    public function luckyBoxesCost(): int
    {
        return max(1, $this->settings->integer('games.lucky_boxes_cost', 25));
    }

    public function videoPokerCost(): int
    {
        return max(1, $this->settings->integer('games.video_poker_cost', 30));
    }

    public function baccaratCost(): int
    {
        return max(1, $this->settings->integer('games.baccarat_cost', 25));
    }

    public function sicBoCost(): int
    {
        return max(1, $this->settings->integer('games.sic_bo_cost', 20));
    }

    public function dragonTigerCost(): int
    {
        return max(1, $this->settings->integer('games.dragon_tiger_cost', 15));
    }

    public function limboCost(): int
    {
        return max(1, $this->settings->integer('games.limbo_cost', 10));
    }

    public function towerCost(): int
    {
        return max(1, $this->settings->integer('games.tower_cost', 25));
    }

    public function diceOuCost(): int
    {
        return max(1, $this->settings->integer('games.dice_ou_cost', 10));
    }

    public function rpsCost(): int
    {
        return max(1, $this->settings->integer('games.rps_cost', 10));
    }

    public function memoryCost(): int
    {
        return max(1, $this->settings->integer('games.memory_cost', 20));
    }

    public function bingoCost(): int
    {
        return max(1, $this->settings->integer('games.bingo_cost', 20));
    }

    public function coinPusherCost(): int
    {
        return max(1, $this->settings->integer('games.coin_pusher_cost', 15));
    }

    public function jackpotCost(): int
    {
        return max(1, $this->settings->integer('games.jackpot_cost', 50));
    }

    public function battleCost(): int
    {
        return max(1, $this->settings->integer('games.battle_cost', 30));
    }

    public function tournamentCost(): int
    {
        return max(1, $this->settings->integer('games.tournament_cost', 100));
    }

    public function costOf(string $game): int
    {
        return match ($game) {
            self::COINFLIP => $this->coinflipCost(),
            self::DICE => $this->diceCost(),
            self::ROULETTE => $this->rouletteCost(),
            self::SLOTS => $this->slotsCost(),
            self::MINES => $this->minesCost(),
            self::CRASH => $this->crashCost(),
            self::PLINKO => $this->plinkoCost(),
            self::SCRATCH => $this->scratchCost(),
            self::BLACKJACK => $this->blackjackCost(),
            self::WHEEL => $this->wheelCost(),
            self::HIGHER_LOWER => $this->higherLowerCost(),
            self::KENO => $this->kenoCost(),
            self::LUCKY_BOXES => $this->luckyBoxesCost(),
            self::VIDEO_POKER => $this->videoPokerCost(),
            self::BACCARAT => $this->baccaratCost(),
            self::SIC_BO => $this->sicBoCost(),
            self::DRAGON_TIGER => $this->dragonTigerCost(),
            self::LIMBO => $this->limboCost(),
            self::TOWER => $this->towerCost(),
            self::DICE_OU => $this->diceOuCost(),
            self::RPS => $this->rpsCost(),
            self::MEMORY => $this->memoryCost(),
            self::BINGO => $this->bingoCost(),
            self::COIN_PUSHER => $this->coinPusherCost(),
            self::JACKPOT => $this->jackpotCost(),
            self::BATTLE => $this->battleCost(),
            self::TOURNAMENT => $this->tournamentCost(),
            default => 0,
        };
    }

    /**
     * Jeux disponibles, prêts à l'affichage.
     *
     * @return list<array{id: string, name: string, icon: string, description: string, cost: int, category: string}>
     */
    public function games(): array
    {
        return [
            [
                'id' => self::COINFLIP,
                'name' => 'Pile ou Face',
                'icon' => 'coin',
                'description' => 'Pile ou face, double ou rien. La moitié du temps, '
                    . 'vous repartez gagnant.',
                'cost' => $this->coinflipCost(),
                'category' => self::CAT_DICE,
            ],
            [
                'id' => self::DICE,
                'name' => 'Dés',
                'icon' => 'dice',
                'description' => 'Deux dés de 1 à 6. Pariez sur la somme (2 à 12) : '
                    . 'plus elle est rare, plus elle paie (de 5,5× à 33×).',
                'cost' => $this->diceCost(),
                'category' => self::CAT_DICE,
            ],
            [
                'id' => self::ROULETTE,
                'name' => 'Roulette',
                'icon' => 'roulette',
                'description' => 'Roulette européenne : rouge, noir, vert ou '
                    . 'un numéro précis (×35). La bille décide.',
                'cost' => $this->rouletteCost(),
                'category' => self::CAT_CASINO,
            ],
            [
                'id' => self::SLOTS,
                'name' => 'Machine à sous',
                'icon' => 'slots',
                'description' => 'Trois rouleaux, six symboles. Alignez-en trois '
                    . 'pour décrocher le gros lot.',
                'cost' => $this->slotsCost(),
                'category' => self::CAT_CASINO,
            ],
            [
                'id' => self::MINES,
                'name' => 'Mines',
                'icon' => 'mine',
                'description' => 'Démineur interactif : 3 niveaux, cliquez les '
                    . 'cases une par une et encaissez quand vous voulez.',
                'cost' => $this->minesCost(),
                'category' => self::CAT_MULTIPLIER,
            ],
            [
                'id' => self::CRASH,
                'name' => 'Crash',
                'icon' => 'crash',
                'description' => 'Une fusée décolle. Fixez une cible et '
                    . 'espérez que le crash vienne après.',
                'cost' => $this->crashCost(),
                'category' => self::CAT_MULTIPLIER,
            ],
            [
                'id' => self::PLINKO,
                'name' => 'Plinko',
                'icon' => 'plinko',
                'description' => 'Une bille tombe à travers un champ de clous. '
                    . 'Les bords paient gros, le centre paie peu.',
                'cost' => $this->plinkoCost(),
                'category' => self::CAT_MULTIPLIER,
            ],
            [
                'id' => self::SCRATCH,
                'name' => 'Scratch Card',
                'icon' => 'scratch',
                'description' => 'Grattez 9 symboles. Trois identiques sur une ligne '
                    . 'et vous décrochez 4,5× votre mise.',
                'cost' => $this->scratchCost(),
                'category' => self::CAT_ARCADE,
            ],
            [
                'id' => self::BLACKJACK,
                'name' => 'Blackjack',
                'icon' => 'blackjack',
                'description' => 'Approchez 21 sans le dépasser. Le croupier tire '
                    . 'à 17. Gain 2× la mise.',
                'cost' => $this->blackjackCost(),
                'category' => self::CAT_CARDS,
            ],
            [
                'id' => self::WHEEL,
                'name' => 'Wheel of Fortune',
                'icon' => 'wheel',
                'description' => 'Une roue, 8 segments. Du zéro au ×2,5, '
                    . 'tout est affaire de chance.',
                'cost' => $this->wheelCost(),
                'category' => self::CAT_ARCADE,
            ],
            [
                'id' => self::HIGHER_LOWER,
                'name' => 'Higher / Lower',
                'icon' => 'higher_lower',
                'description' => 'Une carte est montrée. La suivante sera-t-elle '
                    . 'plus haute ou plus basse ?',
                'cost' => $this->higherLowerCost(),
                'category' => self::CAT_CARDS,
            ],
            [
                'id' => self::KENO,
                'name' => 'Keno',
                'icon' => 'keno',
                'description' => 'Choisissez 5 numéros parmi 40. 20 sont tirés. '
                    . '5/5 rapporte 10× la mise.',
                'cost' => $this->kenoCost(),
                'category' => self::CAT_CASINO,
            ],
            [
                'id' => self::LUCKY_BOXES,
                'name' => 'Lucky Boxes',
                'icon' => 'lucky_boxes',
                'description' => 'Trois coffres s\'ouvrent. Chacun cache un '
                    . 'multiplicateur — ou rien du tout.',
                'cost' => $this->luckyBoxesCost(),
                'category' => self::CAT_ARCADE,
            ],
            [
                'id' => self::VIDEO_POKER,
                'name' => 'Video Poker',
                'icon' => 'video_poker',
                'description' => '5 cartes distribuées. Gardez les bonnes, '
                    . 'relancez le tirage. Quinte flush royale : ×100.',
                'cost' => $this->videoPokerCost(),
                'category' => self::CAT_CARDS,
            ],
            [
                'id' => self::BACCARAT,
                'name' => 'Baccarat',
                'icon' => 'baccarat',
                'description' => 'Joueur vs Banque. Le plus proche de 9 gagne. '
                    . 'Punto banco, aucune décision.',
                'cost' => $this->baccaratCost(),
                'category' => self::CAT_CARDS,
            ],
            [
                'id' => self::SIC_BO,
                'name' => 'Sic Bo',
                'icon' => 'sic_bo',
                'description' => 'Trois dés lancés. Pariez sur la somme, '
                    . 'un double ou un triple. Jusqu\'à ×150.',
                'cost' => $this->sicBoCost(),
                'category' => self::CAT_DICE,
            ],
            [
                'id' => self::DRAGON_TIGER,
                'name' => 'Dragon Tiger',
                'icon' => 'dragon_tiger',
                'description' => 'Deux cartes tirées. La plus haute gagne. '
                    . 'Dragon, Tiger ou Égalité (×8).',
                'cost' => $this->dragonTigerCost(),
                'category' => self::CAT_CARDS,
            ],
            [
                'id' => self::LIMBO,
                'name' => 'Limbo',
                'icon' => 'limbo',
                'description' => 'Choisissez un multiplicateur cible. '
                    . 'Si le tirage dépasse la cible, vous gagnez.',
                'cost' => $this->limboCost(),
                'category' => self::CAT_MULTIPLIER,
            ],
            [
                'id' => self::TOWER,
                'name' => 'Tower',
                'icon' => 'tower',
                'description' => 'Montez étage par étage. Chaque étage cache '
                    . 'des pièges. Encaissez quand vous voulez.',
                'cost' => $this->towerCost(),
                'category' => self::CAT_MULTIPLIER,
            ],
            [
                'id' => self::DICE_OU,
                'name' => 'Dice Over/Under',
                'icon' => 'dice_ou',
                'description' => 'Choisissez un seuil, pariez over ou under. '
                    . 'Le multiplicateur s\'ajuste au risque.',
                'cost' => $this->diceOuCost(),
                'category' => self::CAT_DICE,
            ],
            [
                'id' => self::RPS,
                'name' => 'Pierre-Feuille-Ciseaux',
                'icon' => 'rps',
                'description' => 'Le classique. Battez l\'ordinateur '
                    . 'pour gagner 1,8× votre mise.',
                'cost' => $this->rpsCost(),
                'category' => self::CAT_ARCADE,
            ],
            [
                'id' => self::MEMORY,
                'name' => 'Memory',
                'icon' => 'memory',
                'description' => 'Retournez les cartes pour trouver les paires. '
                    . 'Moins d\'essais = plus de gain.',
                'cost' => $this->memoryCost(),
                'category' => self::CAT_ARCADE,
            ],
            [
                'id' => self::BINGO,
                'name' => 'Bingo',
                'icon' => 'bingo',
                'description' => 'Une grille 5×5, des numéros tirés. '
                    . 'Complétez une ligne pour gagner.',
                'cost' => $this->bingoCost(),
                'category' => self::CAT_CASINO,
            ],
            [
                'id' => self::COIN_PUSHER,
                'name' => 'Coin Pusher',
                'icon' => 'coin_pusher',
                'description' => 'Des pièces tombent sur un plateau. '
                    . 'Poussez-les par-dessus le bord pour gagner.',
                'cost' => $this->coinPusherCost(),
                'category' => self::CAT_ARCADE,
            ],
            [
                'id' => self::JACKPOT,
                'name' => 'Jackpot',
                'icon' => 'jackpot',
                'description' => 'Un pot commun qui grossit à chaque partie. '
                    . 'Un joueur est tiré au sort et remporte le pot.',
                'cost' => $this->jackpotCost(),
                'category' => self::CAT_JACKPOT,
            ],
            [
                'id' => self::BATTLE,
                'name' => 'Battle 1v1',
                'icon' => 'battle',
                'description' => 'Affrontez l\'ordinateur. Le gagnant '
                    . 'prend la mise des deux côtés.',
                'cost' => $this->battleCost(),
                'category' => self::CAT_DICE,
            ],
            [
                'id' => self::TOURNAMENT,
                'name' => 'Tournament',
                'icon' => 'tournament',
                'description' => '5 épreuves, un score cumulé. '
                    . 'Les meilleurs remportent les récompenses.',
                'cost' => $this->tournamentCost(),
                'category' => self::CAT_JACKPOT,
            ],
        ];
    }
}