<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Community;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Games\GameCatalog;
use AtlasTorrent\Services\Games\GameService;

/**
 * Mini-jeux : divertissement payé en points bonus.
 *
 * Le contrôleur ne décide ni des coûts ni des gains — il valide la forme de
 * la demande, appelle le service, et rapporte le verdict. Le solde et les
 * tarifs sont toujours revérifiés côté service, jamais tenus pour acquis
 * depuis le formulaire.
 *
 * Les requêtes AJAX reçoivent une réponse JSON (pour les animations côté
 * client) ; les requêtes classiques reçoivent une redirection avec flash.
 */
final class GameController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly GameService $games,
        private readonly GameCatalog $catalog,
        private readonly UserRepository $users,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        $userId = (int) $this->auth->id();
        $user = $this->users->findById($userId);

        return $this->render('games.index', [
            'title' => 'Mini-jeux',
            'active' => 'games',
            'ouverte' => $this->catalog->enabled(),
            'solde' => $user?->bonusPoints ?? 0.0,
            'jeux' => $this->catalog->games(),
            'categories' => GameCatalog::CATEGORIES,
        ]);
    }

    /**
     * Joue une partie. Un seul point d'entrée : le jeu demandé décide de la
     * suite, ce qui évite autant de routes que de jeux.
     */
    public function play(Request $request): Response
    {
        $data = $this->validate($request, [
            'game' => 'required|string',
        ], [
            'game.required' => 'Choisissez un jeu.',
        ]);

        $resultat = $this->games->play(
            (int) $this->auth->id(),
            (string) $data['game'],
            (string) $request->string('choice'),
        );

        // Requête AJAX (animations côté client) : JSON avec le résultat.
        if ($request->expectsJson()) {
            $userId = (int) $this->auth->id();
            $user = $this->users->findById($userId);

            return $this->json([
                'ok' => $resultat['ok'],
                'message' => $resultat['message'],
                'game' => $resultat['game'],
                'result' => $resultat['result'],
                'reward' => $resultat['reward'],
                'cost' => $resultat['cost'],
                'data' => $resultat['data'],
                'balance' => $user?->bonusPoints ?? 0.0,
            ]);
        }

        // Requête classique : redirection avec flash.
        $this->flash($resultat['ok'] ? 'success' : 'danger', $resultat['message']);

        return $this->redirect('/mini-jeux');
    }

    /**
     * Révèle une case dans une partie de Mines interactive.
     */
    public function revealMines(Request $request): Response
    {
        $data = $this->validate($request, [
            'game_id' => 'required|integer',
            'position' => 'required|integer',
        ], [
            'game_id.required' => 'Partie introuvable.',
            'position.required' => 'Position invalide.',
        ]);

        $resultat = $this->games->revealMines(
            (int) $this->auth->id(),
            (int) $data['game_id'],
            (int) $data['position'],
        );

        if ($request->expectsJson()) {
            $userId = (int) $this->auth->id();
            $user = $this->users->findById($userId);

            return $this->json([
                'ok' => $resultat['ok'],
                'message' => $resultat['message'],
                'game' => $resultat['game'],
                'result' => $resultat['result'],
                'reward' => $resultat['reward'],
                'cost' => $resultat['cost'],
                'data' => $resultat['data'],
                'balance' => $user?->bonusPoints ?? 0.0,
            ]);
        }

        $this->flash($resultat['ok'] ? 'success' : 'danger', $resultat['message']);

        return $this->redirect('/mini-jeux');
    }

    /**
     * Encaisse les gains d'une partie de Mines interactive.
     */
    public function cashoutMines(Request $request): Response
    {
        $data = $this->validate($request, [
            'game_id' => 'required|integer',
        ], [
            'game_id.required' => 'Partie introuvable.',
        ]);

        $resultat = $this->games->cashoutMines(
            (int) $this->auth->id(),
            (int) $data['game_id'],
        );

        if ($request->expectsJson()) {
            $userId = (int) $this->auth->id();
            $user = $this->users->findById($userId);

            return $this->json([
                'ok' => $resultat['ok'],
                'message' => $resultat['message'],
                'game' => $resultat['game'],
                'result' => $resultat['result'],
                'reward' => $resultat['reward'],
                'cost' => $resultat['cost'],
                'data' => $resultat['data'],
                'balance' => $user?->bonusPoints ?? 0.0,
            ]);
        }

        $this->flash($resultat['ok'] ? 'success' : 'danger', $resultat['message']);

        return $this->redirect('/mini-jeux');
    }

    /**
     * Révèle une tuile dans une partie de Tower interactive.
     */
    public function revealTower(Request $request): Response
    {
        $data = $this->validate($request, [
            'game_id' => 'required|integer',
            'tile' => 'required|integer',
        ], [
            'game_id.required' => 'Partie introuvable.',
            'tile.required' => 'Tuile invalide.',
        ]);

        $resultat = $this->games->revealTower(
            (int) $this->auth->id(),
            (int) $data['game_id'],
            (int) $data['tile'],
        );

        if ($request->expectsJson()) {
            $userId = (int) $this->auth->id();
            $user = $this->users->findById($userId);

            return $this->json([
                'ok' => $resultat['ok'],
                'message' => $resultat['message'],
                'game' => $resultat['game'],
                'result' => $resultat['result'],
                'reward' => $resultat['reward'],
                'cost' => $resultat['cost'],
                'data' => $resultat['data'],
                'balance' => $user?->bonusPoints ?? 0.0,
            ]);
        }

        $this->flash($resultat['ok'] ? 'success' : 'danger', $resultat['message']);

        return $this->redirect('/mini-jeux');
    }

    /**
     * Encaisse les gains d'une partie de Tower interactive.
     */
    public function cashoutTower(Request $request): Response
    {
        $data = $this->validate($request, [
            'game_id' => 'required|integer',
        ], [
            'game_id.required' => 'Partie introuvable.',
        ]);

        $resultat = $this->games->cashoutTower(
            (int) $this->auth->id(),
            (int) $data['game_id'],
        );

        if ($request->expectsJson()) {
            $userId = (int) $this->auth->id();
            $user = $this->users->findById($userId);

            return $this->json([
                'ok' => $resultat['ok'],
                'message' => $resultat['message'],
                'game' => $resultat['game'],
                'result' => $resultat['result'],
                'reward' => $resultat['reward'],
                'cost' => $resultat['cost'],
                'data' => $resultat['data'],
                'balance' => $user?->bonusPoints ?? 0.0,
            ]);
        }

        $this->flash($resultat['ok'] ? 'success' : 'danger', $resultat['message']);

        return $this->redirect('/mini-jeux');
    }
}