<?php

declare(strict_types=1);

use AtlasTorrent\Core\Exceptions\MethodNotAllowedException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Routing\Router;

return static function (TestRunner $test): void {
    $test->suite('Request');

    $request = Request::create('POST', '/torrents', ['page' => '2'], ['title' => 'Exemple']);

    $test->same('méthode', 'POST', $request->method());
    $test->same('chemin', '/torrents', $request->path());
    $test->same('paramètre de requête', '2', $request->query('page'));
    $test->same('champ du corps', 'Exemple', $request->input('title'));
    $test->assert('filled() sur champ renseigné', $request->filled('title'));
    $test->assert('filled() faux sur champ absent', !$request->filled('inconnu'));
    $test->same('octet nul retiré des chaînes', 'ab', Request::create('POST', '/', [], ['x' => "a\0b"])->string('x'));

    $test->suite('Response');

    $response = Response::html('<p>ok</p>')->withHeader('X-Test', 'valeur');

    $test->same('statut par défaut', 200, $response->status());
    $test->same('en-tête ajouté', 'valeur', $response->headers()['x-test']);
    // withHeader() doit retourner un clone : sans cela, un middleware pourrait
    // altérer la réponse d'un autre à son insu.
    $original = Response::html('x');
    $modified = $original->withHeader('X-Autre', '1');

    $test->assert('withHeader() retourne une nouvelle instance', $original !== $modified);
    $test->assert('l\'original reste intact', !array_key_exists('x-autre', $original->headers()));
    $test->assert('le clone porte l\'en-tête', array_key_exists('x-autre', $modified->headers()));

    $test->same('JSON encodé', '{"a":1}', (new JsonResponse(['a' => 1]))->content());

    $test->suite('Router');

    $router = new Router();
    $router->get('/', static fn (): string => 'accueil')->setName('home');
    $router->get('/torrents/{id:\d+}', static fn (): string => 'torrent')->setName('torrents.show');
    $router->post('/torrents', static fn (): string => 'création');

    $test->same('route racine', '/', $router->match('GET', '/')['route']->uri());
    $test->same(
        'paramètre extrait',
        ['id' => '42'],
        $router->match('GET', '/torrents/42')['parameters'],
    );
    $test->same('génération d\'URL nommée', '/torrents/7', $router->url('torrents.show', ['id' => 7]));

    $test->throws(
        'route inconnue → 404',
        NotFoundException::class,
        static fn () => $router->match('GET', '/inexistante'),
    );

    $test->throws(
        'contrainte numérique respectée',
        NotFoundException::class,
        static fn () => $router->match('GET', '/torrents/abc'),
    );

    $test->throws(
        'mauvais verbe → 405',
        MethodNotAllowedException::class,
        static fn () => $router->match('DELETE', '/torrents'),
    );
};
