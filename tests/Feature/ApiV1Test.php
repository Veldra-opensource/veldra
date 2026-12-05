<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Middleware\AuthenticateApiToken;
use AtlasTorrent\Repositories\ApiTokenRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\ApiTokenService;

/**
 * API publique v1 : ce qui garde la porte.
 *
 * Le groupe de routes est resté vide longtemps ; ce qui compte maintenant
 * n'est pas qu'il réponde, mais qu'il ne réponde qu'à un jeton valide — une
 * API ouverte par erreur donnerait accès au catalogue entier sans compte.
 */
return static function (TestRunner $test): void {
    $basePath = dirname(__DIR__, 2);

    Env::load($basePath . '/.env');
    $config = new Config($basePath . '/config');
    $config->load();

    $logger = new Logger($basePath . '/storage/logs', 'critical');
    $connection = new Connection((array) $config->get('database.connections.migration', []), $logger);

    try {
        $connection->scalar('SELECT 1');
    } catch (DatabaseException) {
        $test->suite('API v1 (ignoré — base injoignable)');

        return;
    }

    $test->suite('API v1');

    $users = new UserRepository($connection);
    $tokens = new ApiTokenService(new ApiTokenRepository($connection));

    $roleId = (int) $connection->scalar(
        'SELECT `id` FROM `roles` WHERE `name` = :n',
        ['n' => 'member'],
    );

    $username = 'apitest_' . bin2hex(random_bytes(4));
    $connection->execute(
        'INSERT INTO `users` (`username`, `username_canonical`, `password_hash`, `secret_code_hash`, `passkey`, `primary_role_id`)
         VALUES (:u, :c, :p, :s, :k, :r)',
        [
            'u' => $username,
            'c' => UserRepository::canonicalize($username),
            'p' => password_hash('x', PASSWORD_DEFAULT),
            's' => password_hash('x', PASSWORD_DEFAULT),
            'k' => bin2hex(random_bytes(32)),
            'r' => $roleId,
        ],
    );

    $userId = (int) $connection->scalar(
        'SELECT `id` FROM `users` WHERE `username_canonical` = :c',
        ['c' => UserRepository::canonicalize($username)],
    );

    $jeton = $tokens->create($userId, 'Suite de tests')['token'];

    $cache = new AtlasTorrent\Core\Cache\FileCache(
        $basePath . '/storage/cache',
        'apitest' . bin2hex(random_bytes(3)),
    );

    $contexte = new ApiContext();
    $middleware = new AuthenticateApiToken($tokens, new RateLimiter($cache), $contexte);

    // Les en-têtes se lisent dans $server, préfixés HTTP_ : la fabrique de
    // Request suit la convention de PHP.
    $requete = static function (array $headers): Request {
        $server = [];

        foreach ($headers as $nom => $valeur) {
            $server['HTTP_' . str_replace('-', '_', strtoupper($nom))] = $valeur;
        }

        return Request::create('GET', '/api/v1/moi', [], [], $server);
    };

    $suivant = static fn (Request $r): AtlasTorrent\Core\Http\Response
        => new AtlasTorrent\Core\Http\Response('passé', 200);

    // --- Sans jeton ----------------------------------------------------------
    $sans = $middleware->handle($requete([]), $suivant);

    $test->same('sans jeton : 401', 401, $sans->status());
    $test->assert('sans jeton : réponse JSON', str_contains($sans->content(), 'jeton_manquant'));
    $test->same('sans jeton : aucun compte lié', null, $contexte->userId());

    $publication = static fn (array $headers, array $query = []): Request
        => Request::create('POST', '/api/v1/torrents', $query, [], $headers);
    $test->same('publication : jeton dans URL refusé', 401,
        $middleware->handle($publication([], ['apikey' => $jeton]), $suivant)->status());
    $test->same('publication : en-tête alternatif refusé', 401,
        $middleware->handle($publication(['HTTP_X_API_TOKEN' => $jeton]), $suivant)->status());

    // --- Jeton inconnu -------------------------------------------------------
    $faux = $middleware->handle(
        $requete(['Authorization' => 'Bearer atlas_' . str_repeat('0', 48)]),
        $suivant,
    );

    $test->same('jeton inconnu : 401', 401, $faux->status());
    $test->same('jeton inconnu : aucun compte lié', null, $contexte->userId());

    // --- Jeton valide --------------------------------------------------------
    $ok = $middleware->handle($requete(['Authorization' => 'Bearer ' . $jeton]), $suivant);

    $test->same('jeton valide : la requête passe', 200, $ok->status());
    $test->same('jeton valide : le compte est transmis au contrôleur', $userId, $contexte->userId());

    // L'en-tête de repli existe pour les clients qui ne peuvent pas fixer
    // `Authorization`.
    $contexteBis = new ApiContext();
    $replis = new AuthenticateApiToken($tokens, new RateLimiter($cache), $contexteBis);
    $replis->handle($requete(['X-Api-Token' => $jeton]), $suivant);

    $test->same('en-tête de repli accepté', $userId, $contexteBis->userId());

    // Le quota global est de 5 000 requêtes par compte.
    $limiter = new RateLimiter($cache);
    $cle = 'api:' . $userId;
    while ($limiter->attempts($cle) < 4999) {
        $limiter->hit($cle, 60);
    }
    $test->same('requête 5000 acceptée', 200,
        $middleware->handle($requete(['Authorization' => 'Bearer ' . $jeton]), $suivant)->status());
    $limitee = $middleware->handle($requete(['Authorization' => 'Bearer ' . $jeton]), $suivant);
    $test->same('requête 5001 limitée', 429, $limitee->status());
    $test->same('quota annoncé', 5000, json_decode($limitee->content(), true)['limit_per_minute']);
    $limiter->clear($cle);

    // --- Jeton révoqué -------------------------------------------------------
    foreach ($tokens->activeFor($userId) as $actif) {
        $tokens->revoke((int) $actif['id'], $userId);
    }

    $contexteApres = new ApiContext();
    $apres = (new AuthenticateApiToken($tokens, new RateLimiter($cache), $contexteApres))
        ->handle($requete(['Authorization' => 'Bearer ' . $jeton]), $suivant);

    $test->same('jeton révoqué : 401', 401, $apres->status());
    $test->same('jeton révoqué : aucun compte lié', null, $contexteApres->userId());

    // --- Nettoyage -----------------------------------------------------------
    $connection->execute('DELETE FROM `api_tokens` WHERE `user_id` = :id', ['id' => $userId]);
    $connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);

    $test->same('nettoyage du compte de test', null, $users->findById($userId));
};
