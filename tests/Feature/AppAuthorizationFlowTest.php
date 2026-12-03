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
use AtlasTorrent\Services\AppAuthorizationService;

/**
 * « Se connecter avec Veldra », de bout en bout : code délivré après
 * consentement, échangé une seule fois contre un jeton de publication, et
 * seulement par qui connaît le secret PKCE.
 */
return static function (TestRunner $test): void {
    /** @var Application $application */
    $application = require dirname(__DIR__, 2) . '/bootstrap/app.php';
    $container = (new ReflectionProperty($application, 'container'))->getValue($application);
    assert($container instanceof Container);

    $connection = $container->make(Connection::class);

    try {
        $connection->scalar('SELECT 1 FROM `app_authorizations` LIMIT 1');
    } catch (DatabaseException) {
        $test->suite('Autorisation d’application (ignorée — base ou table absente)');

        return;
    }

    $test->suite('Autorisation d’application');
    $container->instance(SessionStore::class, new InMemorySession());

    $hash = $container->make(Hash::class);
    $roleId = (int) $connection->scalar('SELECT `id` FROM `roles` WHERE `name` = :n', ['n' => 'member']);
    $username = 'appauth_' . bin2hex(random_bytes(4));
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

    try {
        $appel = static function (array $body) use ($application): Response {
            $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '203.0.113.' . random_int(1, 254)];

            return $application->handle(Request::create('POST', '/api/v1/application/jeton', [], $body, $server));
        };
        $json = static fn (Response $r): array => (array) json_decode($r->content(), true);

        $service = $container->make(AppAuthorizationService::class);
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = AppAuthorizationService::challengeFor($verifier);

        $code = $service->issue($userId, 'veldra-upload', $challenge);
        $test->same('mauvais secret PKCE refusé', 400, $appel(['code' => $code, 'code_verifier' => str_repeat('a', 64)])->status());

        $ok = $appel(['code' => $code, 'code_verifier' => $verifier, 'device' => 'PC Linux']);
        $donnees = $json($ok);
        $test->same('bon secret : jeton délivré', 200, $ok->status());
        $test->assert('jeton au format du site', str_starts_with((string) ($donnees['token'] ?? ''), 'atlas_'));
        $test->same('portée de publication seulement', ['upload'], $donnees['scopes'] ?? null);
        $test->same('pseudo renvoyé', $username, $donnees['username'] ?? null);
        $test->same('le jeton ouvre /api/v1/moi', 200, $application->handle(Request::create('GET', '/api/v1/moi', [], [], [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $donnees['token'],
        ]))->status());
        $test->same('jeton nommé d’après l’application', 'Veldra Upload — PC Linux', (string) $connection->scalar(
            'SELECT `name` FROM `api_tokens` WHERE `user_id` = :u ORDER BY `id` DESC LIMIT 1', ['u' => $userId],
        ));

        $test->same('le code ne sert qu’une fois', 400, $appel(['code' => $code, 'code_verifier' => $verifier])->status());

        $code = $service->issue($userId, 'veldra-upload', $challenge);
        $connection->execute('UPDATE `app_authorizations` SET `expires_at` = NOW() - INTERVAL 1 SECOND WHERE `user_id` = :u', ['u' => $userId]);
        $test->same('code expiré refusé', 400, $appel(['code' => $code, 'code_verifier' => $verifier])->status());

        $test->throws('application inconnue refusée', \AtlasTorrent\Core\Exceptions\ForbiddenException::class, static fn () => $service->issue($userId, 'inconnue', $challenge));
    } finally {
        $connection->execute('DELETE FROM `users` WHERE `id` = :u', ['u' => $userId]);
    }
};
