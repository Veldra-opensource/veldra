<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\ApiTokenService;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\AppAuthorizationService;
use AtlasTorrent\Services\AppSiteLoginService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\Staff\MaintenanceService;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\LoginSuccessLimit;
use AtlasTorrent\Services\LoginThrottle;

/**
 * « Se connecter avec Veldra » : consentement sur le site, puis échange du
 * code par l'application (voir AppAuthorizationService).
 *
 * Le parcours ne passe jamais par un formulaire de l'application : le membre
 * se connecte sur le site lui-même, et l'application n'obtient qu'un jeton
 * révocable depuis Paramètres › Accès.
 */
final class AppAuthorizationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly AppAuthorizationService $authorizations,
        private readonly ApiTokenService $tokens,
        private readonly LoginThrottle $throttle,
        private readonly UserRepository $users,
        private readonly AppSiteLoginService $siteLogins,
        private readonly ApiContext $context,
        private readonly MaintenanceService $maintenance,
        private readonly PermissionService $permissions,
        private readonly LoginSuccessLimit $successLimit,
    ) {
        parent::__construct($view, $session);
    }

    /** Page de consentement. */
    public function show(Request $request): Response
    {
        [$clientId, $client, $challenge] = $this->demande($request);
        $userId = $this->auth->id() ?? throw new ForbiddenException();

        return $this->render('auth.app-authorize', [
            'title' => 'Autoriser ' . $client['name'],
            'clientId' => $clientId,
            'clientName' => $client['name'],
            'challenge' => $challenge,
            'scopeLabels' => array_map(
                static fn (string $scope): string => ApiTokenService::SCOPES[$scope] ?? $scope,
                $client['scopes'],
            ),
            'username' => $this->users->findById($userId)?->username ?? '',
            'tokenCount' => count($this->tokens->activeFor($userId)),
            'maxTokens' => ApiTokenService::MAX_ACTIVE,
            'minutes' => intdiv(AppAuthorizationService::TTL_SECONDS, 60),
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    /** Réponse du membre : accepter ou refuser. */
    public function decide(Request $request): Response
    {
        [$clientId, , $challenge] = $this->demande($request);
        $userId = $this->auth->id() ?? throw new ForbiddenException();

        // Le compte de démonstration est partagé : il ne crée aucun jeton
        // (RejectPreviewUser le refuse déjà, ceci double la garde).
        if ($this->auth->user()?->isPreview === true) {
            throw new ForbiddenException('Ce compte est en lecture seule.');
        }

        if ($request->string('decision') !== 'accepter') {
            return $this->redirect('/application/refusee');
        }

        $code = $this->authorizations->issue($userId, $clientId, $challenge);

        // L'application lit le code dans l'adresse de cette page, sur le site
        // lui-même : aucune redirection vers une adresse tierce.
        return $this->redirect('/application/autorisee?code=' . rawurlencode($code));
    }

    public function granted(): Response
    {
        return $this->render('auth.app-authorized', [
            'title' => 'Application autorisée',
            'granted' => true,
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function denied(): Response
    {
        return $this->render('auth.app-authorized', [
            'title' => 'Autorisation refusée',
            'granted' => false,
        ])->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    /**
     * Échange du code par l'application (POST /api/v1/application/jeton).
     *
     * Sans session ni jeton : la preuve est le couple code + secret PKCE.
     */
    public function exchange(Request $request): Response
    {
        if ($this->throttle->originBlocked($request)) {
            return new JsonResponse(['error' => 'trop_de_tentatives', 'message' => 'Trop de tentatives. Réessayez dans quelques minutes.'], 429);
        }

        try {
            $result = $this->authorizations->exchange(
                $request->string('code'),
                $request->string('code_verifier'),
                $request->string('device'),
            );
        } catch (ForbiddenException $refus) {
            return new JsonResponse(['error' => 'trop_de_jetons', 'message' => $refus->getMessage()], 409);
        }

        if ($result === null) {
            $this->throttle->recordOriginFailure($request);

            return new JsonResponse([
                'error' => 'code_invalide',
                'message' => 'Cette autorisation a expiré ou a déjà servi. Recommencez depuis l’application.',
            ], 400);
        }

        return (new JsonResponse([
            'token' => $result['token'],
            'scopes' => $result['scopes'],
            'username' => $this->users->findById($result['user_id'])?->username ?? '',
        ]))->withHeaders(['Cache-Control' => 'no-store']);
    }

    /**
     * Code d'ouverture du site (POST /api/v1/application/session-site).
     *
     * Authentifié par jeton (AuthenticateApiToken). Le jeton doit porter la
     * portée `site`, choisie par le membre : une session du site donne plus
     * de droits que le jeton seul.
     */
    public function siteCode(Request $request): Response
    {
        $userId = $this->context->userId() ?? throw new ForbiddenException();

        // Jeton exigé dans l'en-tête Authorization : jamais par `apikey` dans
        // une adresse (Torznab), qui finit dans des historiques et des logs.
        if (!str_starts_with(trim((string) $request->header('Authorization')), 'Bearer ')) {
            return new JsonResponse([
                'error' => 'jeton_entete',
                'message' => 'Présentez le jeton dans l’en-tête Authorization.',
            ], 401);
        }

        if (!$this->context->hasScope(ApiTokenService::SCOPE_SITE)) {
            return new JsonResponse([
                'error' => 'portee_insuffisante',
                'message' => 'Ce jeton ne peut pas ouvrir le site. Autorisez-le dans Paramètres › Accès '
                    . '(« Ouvrir le site dans Veldra Upload »).',
            ], 403);
        }

        if ($this->users->findById($userId)?->isPreview === true) {
            return new JsonResponse(['error' => 'lecture_seule', 'message' => 'Ce compte est en lecture seule.'], 403);
        }

        return (new JsonResponse([
            'code' => $this->siteLogins->issue($userId),
            'path' => '/application/ouvrir-session',
            'expires_in' => AppSiteLoginService::TTL_SECONDS,
        ]))->withHeaders(['Cache-Control' => 'no-store']);
    }

    /**
     * Ouverture de la session dans le navigateur intégré de Veldra Upload.
     *
     * POST avec l'en-tête X-Veldra-Upload : un formulaire d'un autre site ne
     * peut pas le poser, si bien que personne ne peut forcer un navigateur à
     * ouvrir la session d'un compte choisi par un tiers.
     */
    public function openSession(Request $request): Response
    {
        if ($request->header(AppSiteLoginService::HEADER) !== 'session') {
            throw new ForbiddenException('Ouverture réservée à Veldra Upload.');
        }

        if ($this->throttle->originBlocked($request)) {
            throw new ForbiddenException('Trop de tentatives. Réessayez dans quelques minutes.');
        }

        $userId = $this->siteLogins->consume($request->string('code'));

        if ($userId === null) {
            $this->throttle->recordOriginFailure($request);
            $this->flash('danger', 'Ouverture du site expirée. Connectez-vous normalement.');

            return $this->redirect('/connexion');
        }

        if ($this->maintenance->isMaintenance() && !$this->permissions->has($userId, 'admin.access')) {
            $this->flash('warning', 'Le site est en maintenance. Réessayez dans un moment.');

            return $this->redirect('/connexion');
        }

        $user = $this->users->findById($userId);

        if ($user === null || $user->isPreview) {
            throw new ForbiddenException('Ce compte ne peut pas être ouvert ainsi.');
        }

        // Même plafond de connexions réussies que le formulaire (anti-scraper).
        $this->successLimit->record($user->username);

        if ($this->successLimit->exceeded($user->username)) {
            $this->flash('warning', 'Trop de connexions réussies récemment. Réessayez dans un moment.');

            return $this->redirect('/connexion');
        }

        // Une autre session ouverte dans ce navigateur cède la place.
        $this->auth->login($userId);

        return $this->redirect('/');
    }

    /**
     * Application et empreinte PKCE lues dans l'adresse. Une application
     * inconnue ou une empreinte mal formée : page introuvable, sans détail.
     *
     * @return array{0: string, 1: array{name: string, scopes: array<int, string>}, 2: string}
     */
    private function demande(Request $request): array
    {
        $clientId = (string) $request->route('client');
        $challenge = (string) $request->route('challenge');
        $client = AppAuthorizationService::client($clientId);

        if ($client === null || !AppAuthorizationService::validChallenge($challenge)) {
            throw new NotFoundException();
        }

        return [$clientId, $client, $challenge];
    }
}
