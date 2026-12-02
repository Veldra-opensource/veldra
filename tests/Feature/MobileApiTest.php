<?php

declare(strict_types=1);

use AtlasTorrent\Core\Application;
use AtlasTorrent\Core\Container;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\Hash;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\ApiTokenService;

/**
 * API de l'application mobile, de bout en bout : la vraie application, ses
 * vrais middlewares, la vraie base.
 *
 * Ce qui compte : la connexion exige les trois facteurs et subit les mêmes
 * limites que le site ; le jeton délivré ouvre le chat ; un jeton d'API
 * personnel, lui, ne l'ouvre pas ; la déconnexion coupe le jeton.
 */
return static function (TestRunner $test): void {
    /** @var Application $application */
    $application = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $container = (new ReflectionProperty($application, 'container'))->getValue($application);
    assert($container instanceof Container);

    $connection = $container->make(Connection::class);

    try {
        $connection->scalar('SELECT 1 FROM `mobile_sessions` LIMIT 1');
    } catch (DatabaseException) {
        $test->suite('API mobile (ignorée — base ou table absente)');

        return;
    }

    $test->suite('API mobile');

    // Pas de session PHP en ligne de commande : le magasin en mémoire suffit,
    // l'API mobile n'en dépend pas.
    $container->instance(SessionStore::class, new InMemorySession());

    $hash = $container->make(Hash::class);
    $roleId = (int) $connection->scalar('SELECT `id` FROM `roles` WHERE `name` = :n', ['n' => 'member']);
    $username = 'mobile_' . bin2hex(random_bytes(4));

    $connection->execute(
        'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
         VALUES (:u, :c, :p, :s, :k, :r)',
        [
            'u' => $username,
            'c' => UserRepository::canonicalize($username),
            'p' => $hash->make('Phrase de passe 42'),
            's' => $hash->make('01234567'),
            'k' => bin2hex(random_bytes(32)),
            'r' => $roleId,
        ],
    );
    $userId = (int) $connection->scalar(
        'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
        ['c' => UserRepository::canonicalize($username)],
    );

    $appel = static function (string $method, string $path, array $body = [], ?string $jeton = null, array $query = []) use ($application): Response {
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '203.0.113.' . random_int(1, 254)];

        if ($jeton !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $jeton;
        }

        return $application->handle(Request::create($method, $path, $query, $body, $server));
    };
    $json = static fn (Response $r): array => (array) json_decode($r->content(), true);

    // --- Connexion -----------------------------------------------------------
    $faux = $appel('POST', '/api/mobile/v1/connexion', [
        'username' => $username, 'password' => 'Phrase de passe 42', 'secret_code' => '1234567',
    ]);
    $test->same('code faux (zéro initial manquant) : 401', 401, $faux->status());
    $test->same('code faux : message neutre', 'Identifiants incorrects.', $json($faux)['message'] ?? null);
    $test->assert('code faux : aucun jeton', !isset($json($faux)['token']));

    $incomplet = $appel('POST', '/api/mobile/v1/connexion', ['username' => $username, 'password' => 'x']);
    $test->same('code absent : 422', 422, $incomplet->status());

    $ok = $appel('POST', '/api/mobile/v1/connexion', [
        'username' => $username, 'password' => 'Phrase de passe 42', 'secret_code' => '0123 4567', 'device' => "Pixel\n8",
    ]);
    $corps = $json($ok);
    $jeton = (string) ($corps['token'] ?? '');

    $test->same('trois facteurs justes : 200', 200, $ok->status());
    $test->assert('un jeton mobile est délivré', str_starts_with($jeton, 'veldra_m_'));
    $test->same('le profil accompagne le jeton', $username, $corps['user']['username'] ?? null);
    $test->same('seule l’empreinte est stockée', 0, (int) $connection->scalar(
        'SELECT COUNT(*) FROM `mobile_sessions` WHERE `token_hash` = :t',
        ['t' => $jeton],
    ));
    $test->same('nom d’appareil nettoyé', 'Pixel 8', (string) $connection->scalar(
        'SELECT `device_name` FROM `mobile_sessions` WHERE `user_id` = :u',
        ['u' => $userId],
    ));

    // --- Accès avec le jeton -------------------------------------------------
    $test->same('sans jeton : 401', 401, $appel('GET', '/api/mobile/v1/moi')->status());
    $test->same('jeton dans l’URL refusé', 401, $appel('GET', '/api/mobile/v1/moi', [], null, ['apikey' => $jeton])->status());

    $moi = $appel('GET', '/api/mobile/v1/moi', [], $jeton);
    $test->same('jeton mobile : /moi répond', 200, $moi->status());
    $test->same('jeton mobile : bon compte', $userId, $json($moi)['user']['id'] ?? null);

    $salons = $appel('GET', '/api/mobile/v1/chat/salons', [], $jeton);
    $test->same('chat : salons lisibles', 200, $salons->status());
    $test->assert('chat : la liste des salons est fournie', is_array($json($salons)['channels'] ?? null));

    // Le jeton personnel d'API ne donne jamais accès au chat : il est fait
    // pour les outils tiers, pas pour parler au nom du membre.
    $personnel = $container->make(ApiTokenService::class)->create($userId, 'Outil tiers')['token'];
    $test->same('jeton personnel refusé par l’API mobile', 401, $appel('GET', '/api/mobile/v1/chat/salons', [], $personnel)->status());
    $test->same('jeton mobile refusé par l’API v1', 401, $appel('GET', '/api/v1/moi', [], $jeton)->status());

    // Aucun jeton CSRF n'est demandé : la preuve est l'en-tête Authorization.
    $salon = (string) ($json($salons)['channels'][0]['slug'] ?? '');

    if ($salon !== '') {
        $envoi = $appel('POST', '/api/mobile/v1/chat/' . $salon, ['content' => 'Bonjour depuis le téléphone'], $jeton);
        $test->same('chat : un membre peut écrire', 200, $envoi->status());
        $test->same('chat : le message revient tel qu’affiché', 'Bonjour depuis le téléphone', $json($envoi)['message']['content'] ?? null);

        $lus = $appel('GET', '/api/mobile/v1/chat/' . $salon . '/messages', [], $jeton);
        $test->assert('chat : le message est relu', in_array(
            'Bonjour depuis le téléphone',
            array_column($json($lus)['messages'] ?? [], 'content'),
            true,
        ));

        $connection->execute('DELETE FROM `chat_messages` WHERE `user_id` = :u', ['u' => $userId]);
    }

    // --- Sessions et déconnexion ---------------------------------------------
    $liste = $json($appel('GET', '/api/mobile/v1/sessions', [], $jeton))['sessions'] ?? [];
    $test->same('une session listée, marquée courante', [true], array_column($liste, 'current'));

    $test->same('déconnexion : 200', 200, $appel('POST', '/api/mobile/v1/deconnexion', [], $jeton)->status());
    $test->same('après déconnexion : le jeton ne marche plus', 401, $appel('GET', '/api/mobile/v1/moi', [], $jeton)->status());

    // Une session expirée ne vaut plus rien, même jamais révoquée.
    $autre = $json($appel('POST', '/api/mobile/v1/connexion', [
        'username' => $username, 'password' => 'Phrase de passe 42', 'secret_code' => '01234567',
    ]))['token'] ?? '';
    $connection->execute(
        'UPDATE `mobile_sessions` SET `expires_at` = NOW() - INTERVAL 1 MINUTE WHERE `user_id` = :u',
        ['u' => $userId],
    );
    $test->same('session expirée : 401', 401, $appel('GET', '/api/mobile/v1/moi', [], (string) $autre)->status());

    // Changer de mot de passe déconnecte les téléphones.
    $troisieme = (string) ($json($appel('POST', '/api/mobile/v1/connexion', [
        'username' => $username, 'password' => 'Phrase de passe 42', 'secret_code' => '01234567',
    ]))['token'] ?? '');
    $test->same('nouvelle session valide', 200, $appel('GET', '/api/mobile/v1/moi', [], $troisieme)->status());
    $container->make(\AtlasTorrent\Services\AccountService::class)
        ->changePassword($userId, 'Phrase de passe 42', 'Nouvelle phrase solide 2026 !');
    $test->same('mot de passe changé : les sessions mobiles tombent', 401, $appel('GET', '/api/mobile/v1/moi', [], $troisieme)->status());

    // --- Blocage après trop d'échecs -----------------------------------------
    $max = $container->make(\AtlasTorrent\Services\LoginThrottle::class)->maxAttempts();
    $statut = 0;

    for ($i = 0; $i <= $max + 1; $i++) {
        $statut = $appel('POST', '/api/mobile/v1/connexion', [
            'username' => $username, 'password' => 'mauvais', 'secret_code' => '0',
        ])->status();
    }

    $test->same('trop d’échecs : 429', 429, $statut);
    $test->same('bloqué même avec les bons facteurs', 429, $appel('POST', '/api/mobile/v1/connexion', [
        'username' => $username, 'password' => 'Nouvelle phrase solide 2026 !', 'secret_code' => '01234567',
    ])->status());

    // --- Nettoyage -----------------------------------------------------------
    $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);
    $test->same('nettoyage : sessions supprimées avec le compte', 0, (int) $connection->scalar(
        'SELECT COUNT(*) FROM `mobile_sessions` WHERE `user_id` = :u',
        ['u' => $userId],
    ));
};
