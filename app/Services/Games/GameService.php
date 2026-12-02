<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Games;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\GameRepository;
use AtlasTorrent\Repositories\ModuleBanRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;

/**
 * Mini-jeux qui se jouent avec des points bonus.
 *
 * Chaque partie coûte des points (débit) et peut en rapporter (crédit). Le
 * tout se fait atomiquement, dans une transaction avec verrou de ligne : le
 * solde est vérifié sous verrou, débité, puis le gain éventuel est crédité.
 *
 * Le RTP (retour théorique) est volontairement inférieur à 100 % : les jeux
 * consomment des points sur la durée, ils ne sont pas une source de revenu.
 * Un membre qui jouerait indéfiniment finirait par perdre — c'est la propriété
 * qui distingue un jeu d'une ferme à points.
 *
 * @phpstan-type PlayResult array{ok: bool, message: string, game: string, result: string, reward: int, cost: int, data: array<string, mixed>}
 */
final class GameService
{

    use TableGames;
    use CardGames;
    use GridGames;
    use CurveGames;
    use MinesGame;
    use TowerGame;
    use SocialGames;
    public const REASON_GAME = 'game';

    /** Probabilité de seconde chance pour la partie en cours (0 hors mobile). */
    private int $secondChancePercent = 0;

    public function __construct(
        private readonly Connection $connection,
        private readonly GameCatalog $catalog,
        private readonly BonusService $bonus,
        private readonly BonusRepository $ledger,
        private readonly UserRepository $users,
        private readonly SettingRepository $settings,
        private readonly ModuleBanRepository $bans,
        private readonly GameRepository $games,
    ) {
    }

    /**
     * Un membre interdit de jeux ne joue plus, même une partie déjà lancée.
     *
     * Retourne null si rien ne bloque, sinon un message de refus. Vérifié au
     * lancement comme à chaque action interactive : une sanction en cours de
     * partie ne doit pas permettre d'encaisser ce qui a été commencé avant.
     */
    private function gamesBlocked(int $userId, string $game): ?string
    {
        if ($this->bans->banned($userId, ModuleBanRepository::MODULE_GAMES)) {
            return 'Votre accès aux jeux est suspendu.';
        }

        $user = $this->users->findById($userId);

        if ($user === null) {
            return 'Compte introuvable.';
        }

        if ($user->isRestricted()) {
            return 'Les comptes restreints ne peuvent pas jouer.';
        }

        return null;
    }

    /**
     * Joue une partie. Le choix (couleur, côté du dé…) vient du formulaire.
     *
     * @return PlayResult
     */
    public function play(int $userId, string $game, string $choice = '', bool $mobile = false): array
    {
        if (!$this->catalog->enabled()) {
            return $this->refus('Les mini-jeux sont désactivés.', $game);
        }

        $cost = $this->catalog->costOf($game);

        if ($cost <= 0) {
            return $this->refus('Jeu inconnu.', $game);
        }

        $blocked = $this->gamesBlocked($userId, $game);

        if ($blocked !== null) {
            return $this->refus($blocked, $game);
        }

        // Bonus mobile (MobileGameBonus) : décidé ici, d'après le canal
        // authentifié par le contrôleur, jamais d'après la requête.
        $bonus = new MobileGameBonus($this->settings);
        $this->secondChancePercent = $mobile && $bonus->appliesTo($game) ? $bonus->percent() : 0;

        try {
            return $this->dispatch($userId, $game, $cost, $choice);
        } catch (SecondChanceRequested) {
            $this->secondChancePercent = 0;
            $resultat = $this->dispatch($userId, $game, $cost, $choice);

            if ($resultat['ok']) {
                $resultat['data']['mobile_second_chance'] = true;
                $resultat['message'] = 'Seconde chance mobile ! ' . $resultat['message'];
            }

            return $resultat;
        } finally {
            $this->secondChancePercent = 0;
        }
    }

    /**
     * @return PlayResult
     */
    private function dispatch(int $userId, string $game, int $cost, string $choice): array
    {
        return match ($game) {
            GameCatalog::COINFLIP => $this->coinflip($userId, $game, $cost, $choice),
            GameCatalog::DICE => $this->dice($userId, $game, $cost, $choice),
            GameCatalog::ROULETTE => $this->roulette($userId, $game, $cost, $choice),
            GameCatalog::SLOTS => $this->slots($userId, $game, $cost),
            GameCatalog::MINES => $this->mines($userId, $game, $cost, $choice),
            GameCatalog::CRASH => $this->crash($userId, $game, $cost, $choice),
            GameCatalog::PLINKO => $this->plinko($userId, $game, $cost),
            GameCatalog::SCRATCH => $this->scratch($userId, $game, $cost),
            GameCatalog::BLACKJACK => $this->blackjack($userId, $game, $cost, $choice),
            GameCatalog::WHEEL => $this->wheel($userId, $game, $cost),
            GameCatalog::HIGHER_LOWER => $this->higherLower($userId, $game, $cost, $choice),
            GameCatalog::KENO => $this->keno($userId, $game, $cost, $choice),
            GameCatalog::LUCKY_BOXES => $this->luckyBoxes($userId, $game, $cost),
            GameCatalog::VIDEO_POKER => $this->videoPoker($userId, $game, $cost, $choice),
            GameCatalog::BACCARAT => $this->baccarat($userId, $game, $cost, $choice),
            GameCatalog::SIC_BO => $this->sicBo($userId, $game, $cost, $choice),
            GameCatalog::DRAGON_TIGER => $this->dragonTiger($userId, $game, $cost, $choice),
            GameCatalog::LIMBO => $this->limbo($userId, $game, $cost, $choice),
            GameCatalog::TOWER => $this->tower($userId, $game, $cost, $choice),
            GameCatalog::DICE_OU => $this->diceOu($userId, $game, $cost, $choice),
            GameCatalog::RPS => $this->rps($userId, $game, $cost, $choice),
            GameCatalog::MEMORY => $this->memory($userId, $game, $cost),
            GameCatalog::BINGO => $this->bingo($userId, $game, $cost),
            GameCatalog::COIN_PUSHER => $this->coinPusher($userId, $game, $cost),
            GameCatalog::JACKPOT => $this->jackpot($userId, $game, $cost),
            GameCatalog::BATTLE => $this->battle($userId, $game, $cost),
            GameCatalog::TOURNAMENT => $this->tournament($userId, $game, $cost),
            default => $this->refus('Jeu inconnu.', $game),
        };
    }

    /**
     * Parties interactives en cours (Mines, Tower), pour les reprendre.
     *
     * Rien de ce qui reste caché n'est renvoyé : ni la position des mines, ni
     * celle des pièges.
     *
     * @return array{mines: array<string, mixed>|null, tower: array<string, mixed>|null}
     */
    public function activeGames(int $userId): array
    {
        $mines = null;
        $minesId = $this->games->activeMinesGameId($userId);
        $partie = $minesId === null ? null : $this->games->findMinesGame((int) $minesId);

        if ($partie !== null) {
            $mines = [
                'game_id' => (int) $partie['id'],
                'level' => (int) $partie['level'],
                'grid_size' => (int) $partie['grid_size'],
                'mine_count' => (int) $partie['mine_count'],
                'total_cells' => (int) $partie['grid_size'] ** 2,
                'revealed' => array_map('intval', (array) json_decode((string) $partie['revealed'], true)),
                'multiplier' => (float) $partie['multiplier'],
                'cost' => (int) $partie['cost'],
                'status' => 'active',
            ];
        }

        $tower = null;
        $towerId = $this->games->activeTowerGameId($userId);
        $partie = $towerId === null ? null : $this->games->findTowerGame((int) $towerId);

        if ($partie !== null) {
            $tower = [
                'game_id' => (int) $partie['id'],
                'level' => (int) $partie['level'],
                'tiles' => (int) $partie['tiles'],
                'traps' => (int) $partie['traps'],
                'floors' => 8,
                'current_floor' => (int) $partie['current_floor'],
                'multiplier' => (float) $partie['multiplier'],
                'cost' => (int) $partie['cost'],
                'status' => 'active',
            ];
        }

        return ['mines' => $mines, 'tower' => $tower];
    }

    /**
     * Numéros rouges de la roulette européenne (ordre officiel).
     */
    private const ROULETTE_REDS = [1, 3, 5, 7, 9, 12, 14, 16, 18, 19, 21, 23, 25, 27, 30, 32, 34, 36];

    /**
     * Configuration des niveaux de Mines : grille, mines, multiplicateur par case sûre.
     */
    private const MINES_LEVELS = [
        1 => ['grid_size' => 5, 'mine_count' => 3, 'mult_per_safe' => 1.12],
        2 => ['grid_size' => 6, 'mine_count' => 6, 'mult_per_safe' => 1.15],
        3 => ['grid_size' => 7, 'mine_count' => 10, 'mult_per_safe' => 1.20],
    ];

    /**
     * Tower : variante verticale de Mines. 3 niveaux de difficulté.
     * Niveau 1 : 3 tuiles/étage, 1 piège. Niveau 2 : 4 tuiles, 2 pièges. Niveau 3 : 5 tuiles, 3 pièges.
     * 8 étages. Le joueur monte étage par étage, encaisse quand il veut.
     */
    private const TOWER_LEVELS = [
        1 => ['tiles' => 3, 'traps' => 1, 'mult_per_floor' => 1.25],
        2 => ['tiles' => 4, 'traps' => 2, 'mult_per_floor' => 1.40],
        3 => ['tiles' => 5, 'traps' => 3, 'mult_per_floor' => 1.60],
    ];

    // =====================================================================
    // Règlement atomique
    // =====================================================================

    /**
     * Règle le résultat d'une partie : débit du coût, crédit du gain, le tout
     * atomiquement sous verrou de ligne.
     *
     * @return PlayResult
     */
    private function settle(
        int $userId,
        string $game,
        int $cost,
        int $reward,
        bool $gagne,
        string $message = '',
        array $data = [],
    ): array {
        // Seconde chance mobile : uniquement sur une perte sèche, et avant
        // toute écriture — la partie abandonnée ne coûte rien.
        if (!$gagne && $reward === 0 && (new MobileGameBonus($this->settings))->grantsSecondChance($this->secondChancePercent)) {
            throw new SecondChanceRequested();
        }

        $result = $this->connection->transaction(function () use ($userId, $game, $cost, $reward): int {
            $solde = $this->ledger->lockBalance($userId);

            if ($solde < $cost) {
                return -1;
            }

            $this->ledger->record($userId, -$cost, self::REASON_GAME, $game, null);
            $this->bonus->refresh($userId);

            if ($reward > 0) {
                $this->ledger->record($userId, $reward, self::REASON_GAME, $game . '_win', null);
                $this->bonus->refresh($userId);
            }

            return $reward;
        });

        if ($result === -1) {
            return $this->refus('Solde insuffisant pour jouer.', $game);
        }

        return [
            'ok' => true,
            'message' => $message,
            'game' => $game,
            'result' => $gagne ? 'win' : 'lose',
            'reward' => $result,
            'cost' => $cost,
            'data' => $data,
        ];
    }

    /**
     * @return PlayResult
     */
    private function refus(string $message, string $game): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'game' => $game,
            'result' => 'error',
            'reward' => 0,
            'cost' => 0,
            'data' => [],
        ];
    }
}
