<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Games\GameCatalog;
use AtlasTorrent\Services\Games\GameService;
use AtlasTorrent\Services\Games\MobileGameBonus;
use AtlasTorrent\Services\Mobile\MobileAchievementService;
use AtlasTorrent\Services\Mobile\MobileGuard;

/**
 * Mini-jeux, côté application mobile.
 *
 * Toute partie jouée ici passe `mobile: true` à GameService : c'est le seul
 * endroit qui ouvre le bonus de seconde chance (MobileGameBonus), et il n'est
 * atteignable qu'avec un jeton de session mobile. L'application ne transmet
 * que le jeu et le choix du joueur ; aucune probabilité.
 */
final class MobileGameController
{
    public function __construct(
        private readonly MobileGuard $guard,
        private readonly GameService $games,
        private readonly GameCatalog $catalog,
        private readonly MobileGameBonus $bonus,
        private readonly UserRepository $users,
        private readonly MobileAchievementService $achievements,
    ) {
    }

    public function index(): Response
    {
        $userId = $this->guard->userId();

        return new JsonResponse([
            'enabled' => $this->catalog->enabled(),
            'balance' => $this->balance($userId),
            'categories' => GameCatalog::CATEGORIES,
            'games' => array_map(static fn (array $g): array => [
                'id' => (string) $g['id'],
                'name' => (string) $g['name'],
                'icon' => (string) ($g['icon'] ?? ''),
                'description' => (string) ($g['description'] ?? ''),
                'cost' => (int) $g['cost'],
                'category' => (string) ($g['category'] ?? ''),
            ], $this->catalog->games()),
            'mobile_bonus' => [
                'second_chance_percent' => $this->bonus->percent(),
                // Probabilité effective par jeu, après le garde-fou de RTP ;
                // un jeu absent n'a pas de seconde chance.
                'per_game' => (object) array_filter($this->bonus->table()),
            ],
            'active' => $this->games->activeGames($userId),
        ]);
    }

    public function play(Request $request): Response
    {
        $userId = $this->guard->userId();
        $data = Validator::make($request->all(), [
            'game' => 'required|string|max:40',
            'choice' => 'nullable|string|max:200',
        ], ['game.required' => 'Choisissez un jeu.'])->validate();

        return $this->result($userId, $this->games->play(
            $userId,
            (string) $data['game'],
            (string) ($data['choice'] ?? ''),
            mobile: true,
        ));
    }

    public function reveal(Request $request): Response
    {
        $userId = $this->guard->userId();
        $data = Validator::make($request->all(), [
            'game_id' => 'required|integer',
            'position' => 'required|integer',
        ])->validate();

        $partie = (int) $data['game_id'];
        $case = (int) $data['position'];

        return $this->result($userId, (string) $request->route('game') === GameCatalog::TOWER
            ? $this->games->revealTower($userId, $partie, $case)
            : $this->games->revealMines($userId, $partie, $case));
    }

    public function cashout(Request $request): Response
    {
        $userId = $this->guard->userId();
        $data = Validator::make($request->all(), ['game_id' => 'required|integer'])->validate();
        $partie = (int) $data['game_id'];

        return $this->result($userId, (string) $request->route('game') === GameCatalog::TOWER
            ? $this->games->cashoutTower($userId, $partie)
            : $this->games->cashoutMines($userId, $partie));
    }

    /**
     * @param array<string, mixed> $resultat
     */
    private function result(int $userId, array $resultat): Response
    {
        $succes = [];

        if ($resultat['ok'] && (int) $resultat['reward'] > 0 && !empty($resultat['data']['mobile_second_chance'])) {
            $succes[] = $this->achievements->unlock($userId, MobileAchievementService::SECOND_CHANCE);
        }

        return new JsonResponse([
            'ok' => (bool) $resultat['ok'],
            'message' => (string) $resultat['message'],
            'game' => (string) $resultat['game'],
            'result' => (string) $resultat['result'],
            'reward' => (int) $resultat['reward'],
            'cost' => (int) $resultat['cost'],
            'data' => (object) $resultat['data'],
            'balance' => $this->balance($userId),
            'achievements' => array_values(array_filter($succes)),
        ], $resultat['ok'] ? 200 : 422);
    }

    private function balance(int $userId): float
    {
        return $this->users->findById($userId)?->bonusPoints ?? 0.0;
    }
}
