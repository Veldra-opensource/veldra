<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Auth;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\InvitationService;
use AtlasTorrent\Services\LoginSuccessLimit;
use AtlasTorrent\Services\LoginThrottle;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\MaintenanceService;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Validators\CredentialsInput;

/**
 * Connexion.
 *
 * Trois facteurs : pseudo, mot de passe, code secret numérique (FEATURES.md).
 */
final class LoginController extends Controller
{
    /**
     * Message unique en cas d'échec.
     *
     * SECURITY.md impose de ne jamais révéler laquelle des trois valeurs est
     * fausse, ni si le pseudo existe : toute nuance guiderait une attaque.
     */
    private const FAILURE_MESSAGE = 'Identifiants incorrects.';

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly InvitationService $invitations,
        private readonly LoginThrottle $throttle,
        private readonly LoginSuccessLimit $successLimit,
        private readonly MaintenanceService $maintenance,
        private readonly PermissionService $permissions,
        private readonly SettingRepository $settingRepository,
        private readonly UserRepository $users,
    ) {
        parent::__construct($view, $session);
    }

    public function show(Request $request): Response
    {
        // La suppression détruit la session avec le compte : le message ne peut
        // pas voyager en flash, il arrive donc par l'URL. Sa seule présence
        // n'apprend rien à un tiers — il n'y a aucun pseudo dedans.
        if ($request->query('compte-supprime') !== null) {
            $this->flash('success', 'Votre compte a été supprimé. Merci d’être passé par Veldra.');
        }

        return $this->render('auth.login', [
            'title' => 'Connexion',
            'registrationOpen' => $this->invitations->registrationOpen(),
            'inviteOnly' => $this->invitations->inviteOnly(),
            'previewUser' => $this->settingRepository->boolean('site.preview_user', false),
        ]);
    }

    public function authenticate(Request $request): Response
    {
        $data = Validator::make(CredentialsInput::normalize($request->all()), [
            'username' => 'required|string|max:32',
            'password' => 'required|string|max:255',
            'secret_code' => 'required|integer|range:0,' . AuthService::SECRET_CODE_MAX,
        ], [
            'username.required' => 'Renseignez votre pseudo.',
            'password.required' => 'Renseignez votre mot de passe.',
            'secret_code.required' => 'Renseignez votre code secret.',
            'secret_code.integer' => 'Le code secret est un nombre : il ne peut contenir que des chiffres.',
            'secret_code.range' => 'Le code secret doit être compris entre 0 et ' . AuthService::SECRET_CODE_MAX . '.',
        ])->validate();

        $username = (string) $data['username'];

        $isPreview = $this->users->findByUsername($username)?->isPreview ?? false;

        if (!$isPreview && $this->throttle->tooManyAttempts($username, $request)) {
            return $this->reject(
                $request,
                sprintf(
                    'Ce compte est bloqué après %d tentatives. Réessayez dans %d minutes.',
                    $this->throttle->maxAttempts(),
                    (int) ceil($this->throttle->secondsUntilRetry($username) / 60),
                ),
            );
        }

        $user = $this->auth->attempt($username, (string) $data['password'], (string) $data['secret_code']);

        if ($user === null) {
            if (!$isPreview) {
                $this->throttle->recordFailure($username, $request);
            }

            return $this->reject($request, self::FAILURE_MESSAGE);
        }

        // Pendant la maintenance, seuls ceux qui peuvent la lever entrent. La
        // page de connexion reste ouverte — sans quoi un administrateur
        // déconnecté ne pourrait plus jamais y accéder — mais la session, elle,
        // ne s'ouvre pas pour les autres.
        if ($this->maintenance->isMaintenance()
            && !$this->permissions->has($user->id, 'admin.access')
        ) {
            $this->auth->forget();

            return $this->reject(
                $request,
                'Le site est en maintenance. Réessayez dans un moment.',
            );
        }

        // Anti-scraper : un bot qui aspire le catalogue se reconnecte en
        // boucle (ex. toutes les 15 minutes, 24 h/24). Au-delà du plafond de
        // connexions RÉUSSIES par fenêtre, on refuse poliment et on referme
        // la session qui vient de s'ouvrir. Le compteur est volatil et haché,
        // il n'est jamais persisté (politique Zero Log). La fenêtre n'est pas
        // repoussée par les tentatives suivantes : le flot ne fait pas durer
        // le blocage au-delà de l'heure d'origine.
        if (!$isPreview) {
            $this->successLimit->record($username);

            if ($this->successLimit->exceeded($username)) {
                $this->auth->forget();

                return $this->reject(
                    $request,
                    'Trop de connexions réussies récemment. Réessayez dans un moment.',
                );
            }
        }

        $this->throttle->clear($username);

        // La destination mémorisée avant redirection vers la connexion est un
        // chemin interne, jamais une URL complète.
        $intended = $this->session->getFlash('intended');

        return $this->redirect(is_string($intended) && str_starts_with($intended, '/') ? $intended : '/');
    }

    public function logout(): Response
    {
        $this->auth->logout();

        return $this->redirect('/');
    }

    private function reject(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return $this->json(['message' => $message], 422);
        }

        $this->flash('danger', $message);

        // Le pseudo est réaffiché pour éviter une double saisie ; les deux
        // secrets ne sont jamais renvoyés au navigateur.
        $this->session->flash('old', ['username' => $request->string('username')]);

        return $this->redirect('/connexion');
    }
}
