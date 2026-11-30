<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Staff\Console\OwnerConsoleGate;
use AtlasTorrent\Services\Staff\Console\SqlConsole;
use AtlasTorrent\Services\Staff\Console\TerminalService;
use AtlasTorrent\Services\Staff\ModerationLogService;
use InvalidArgumentException;

/**
 * Console du propriétaire : terminal (local ou SSH) et MySQL.
 *
 * L'accès est filtré par RequireOwnerConsole ; ce contrôleur ajoute le
 * déverrouillage par mot de passe. Les résultats sont rendus directement, sans
 * passer par la session : une sortie de commande ou un résultat de requête ne
 * doit pas être écrit sur le disque du serveur. Rien de ce qui est tapé n'est
 * journalisé (Zero Log) ; seules l'ouverture et la fermeture de la console
 * sont tracées, sans contenu.
 */
final class OwnerConsoleController extends Controller
{
    private const MAX_INPUT = 20_000;

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly OwnerConsoleGate $gate,
        private readonly TerminalService $terminal,
        private readonly SqlConsole $sql,
        private readonly ModerationLogService $log,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        return $this->page();
    }

    public function unlock(Request $request): Response
    {
        $userId = (int) $this->auth->id();

        if (!$this->gate->unlock($userId, $request->string('password'))) {
            $this->flash('error', 'Mot de passe incorrect.');

            return $this->redirect('/administration/console');
        }

        $this->log->record($userId, 'console.unlocked', null, null, 'Console du propriétaire ouverte');

        return $this->redirect('/administration/console');
    }

    public function lock(Request $request): Response
    {
        $this->gate->lock();
        $this->log->record((int) $this->auth->id(), 'console.locked', null, null, 'Console du propriétaire fermée');
        $this->flash('success', 'Console verrouillée.');

        return $this->redirect('/administration');
    }

    public function terminal(Request $request): Response
    {
        if (!$this->gate->isUnlocked()) {
            return $this->locked();
        }

        $target = $request->string('target', TerminalService::LOCAL);
        $command = trim($request->string('command'));

        if ($command === '' || strlen($command) > self::MAX_INPUT) {
            return $this->page(['target' => $target, 'command' => $command, 'terminalError' => 'Commande vide ou trop longue.']);
        }

        try {
            $result = $this->terminal->run($target, $command);
        } catch (InvalidArgumentException $exception) {
            return $this->page(['target' => $target, 'command' => $command, 'terminalError' => $exception->getMessage()]);
        }

        return $this->page(['target' => $target, 'command' => $command, 'terminalResult' => $result]);
    }

    public function sql(Request $request): Response
    {
        if (!$this->gate->isUnlocked()) {
            return $this->locked();
        }

        $query = trim($request->string('query'));

        if ($query === '' || strlen($query) > self::MAX_INPUT) {
            return $this->page(['query' => $query, 'sqlResult' => null, 'sqlError' => 'Requête vide ou trop longue.']);
        }

        return $this->page(['query' => $query, 'sqlResult' => $this->sql->run($query)]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(array $data = []): Response
    {
        // Ni le navigateur ni un proxy ne gardent une sortie de commande.
        return $this->render('admin.console.index', $data + [
            'title' => 'Console',
            'active' => 'admin-console',
            'unlocked' => $this->gate->isUnlocked(),
            'remaining' => $this->gate->remainingSeconds(),
            'targets' => $this->terminal->targets(),
            'target' => TerminalService::LOCAL,
            'command' => '',
            'query' => '',
            'terminalResult' => null,
            'terminalError' => null,
            'sqlResult' => null,
            'sqlError' => null,
        ])->withHeader('Cache-Control', 'no-store');
    }

    private function locked(): Response
    {
        $this->flash('error', 'Console verrouillée : ressaisissez votre mot de passe.');

        return $this->redirect('/administration/console');
    }
}
