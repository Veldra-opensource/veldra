<?php

declare(strict_types=1);

use AtlasTorrent\Core\Cache\ArrayCache;
use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Middleware\ThrottleCatalog;
use AtlasTorrent\Services\LoginSuccessLimit;

/**
 * Session de test : seul l'identifiant est utilisé par ThrottleCatalog.
 */
final class FakeSessionStore implements SessionStore
{
    public function __construct(private readonly string $id)
    {
    }

    public function start(): void
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $default;
    }

    public function put(string $key, mixed $value): void
    {
    }

    public function has(string $key): bool
    {
        return false;
    }

    public function forget(string $key): void
    {
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        return $default;
    }

    public function flash(string $key, mixed $value): void
    {
    }

    public function getFlash(string $key, mixed $default = null): mixed
    {
        return $default;
    }

    public function hasFlash(string $key): bool
    {
        return false;
    }

    public function regenerate(): void
    {
    }

    public function destroy(): void
    {
    }

    public function flush(): void
    {
    }

    public function id(): string
    {
        return $this->id;
    }
}

/**
 * Anti-scraper : plafond de connexions réussies par compte (LoginSuccessLimit)
 * et plafond de pages du catalogue par session (ThrottleCatalog).
 *
 * Les deux compteurs sont volatils et hachés : aucune donnée persistée, aucune
 * IP (politique Zero Log, SECURITY.md).
 */
return static function (TestRunner $test): void {
    $test->suite('Anti-scraper : connexions réussies');

    // Config factice : valeurs volontairement basses pour atteindre le plafond
    // sans boucle. Le sel applicatif est aussi injecté.
    $config = new Config(sys_get_temp_dir());
    $config->set('app.key', 'cle-de-test-antiscraper');
    $config->set('security.success_limit.max_per_window', 4);
    $config->set('security.success_limit.window_seconds', 3600);
    $config->set('security.scrape.max_per_window', 3);
    $config->set('security.scrape.window_seconds', 60);

    $limit = new LoginSuccessLimit(new RateLimiter(new ArrayCache()), $config);

    $test->same('1re connexion comptée', 1, $limit->record('Alice'));
    $test->same('2e connexion comptée', 2, $limit->record('Alice'));
    $test->assert('sous le plafond, pas de refus', !$limit->exceeded('Alice'));
    $test->same('3e connexion comptée', 3, $limit->record('Alice'));
    $test->same('4e connexion comptée', 4, $limit->record('Alice'));
    $test->assert('plafond atteint : refus', $limit->exceeded('Alice'));

    $test->assert('un autre compte reste libre', !$limit->exceeded('Bob'));
    $test->same('1re connexion de Bob comptée', 1, $limit->record('Bob'));

    $test->assert('pseudo insensible à la casse', $limit->exceeded('ALICE'));
    $test->assert('le flot ne prolonge pas le blocage', $limit->exceeded('alice'));

    for ($i = 1; $i <= 4; ++$i) {
        $test->assert('Connexion autorisée, numéro ' . $i, $limit->admit('Charlie'));
    }
    $test->assert('La cinquième connexion est refusée', !$limit->admit('CHARLIE'));

    $test->suite('Anti-scraper : pages du catalogue');

    $middleware = new ThrottleCatalog(
        new RateLimiter(new ArrayCache()),
        $config,
        new FakeSessionStore('session-A'),
    );
    $suivant = static fn (Request $request): Response => new Response('OK');
    $request = Request::create('GET', '/torrents');

    for ($i = 0; $i < 3; ++$i) {
        $test->same('page ' . ($i + 1) . ' autorisée', 200, $middleware->handle($request, $suivant)->status());
    }

    $bloque = $middleware->handle($request, $suivant);
    $test->same('dépassement du quota : 429', 429, $bloque->status());
    $test->assert('message explicite', $bloque->content() !== '');

    // Le flot continu ne repousse pas la fenêtre : toujours 429.
    $test->same('le flot ne réouvre pas la fenêtre', 429, $middleware->handle($request, $suivant)->status());

    // Une autre session n'hérite pas du compteur.
    $autre = new ThrottleCatalog(
        new RateLimiter(new ArrayCache()),
        $config,
        new FakeSessionStore('session-B'),
    );
    $test->same('une autre session passe', 200, $autre->handle($request, $suivant)->status());
};
