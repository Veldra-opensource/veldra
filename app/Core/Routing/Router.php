<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Routing;

use AtlasTorrent\Core\Exceptions\MethodNotAllowedException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use Closure;

/**
 * Table de routage.
 *
 * Les routes sont déclarées dans routes/ et jamais dans les contrôleurs :
 * la carte des URL du site reste lisible en un seul endroit.
 */
final class Router
{
    /** @var array<int, Route> */
    private array $routes = [];

    /** @var array<string, Route> */
    private array $named = [];

    /** @var array{prefix: string, middleware: array<int, class-string>} */
    private array $group = ['prefix' => '', 'middleware' => []];

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function get(string $uri, mixed $handler): Route
    {
        return $this->add(['GET', 'HEAD'], $uri, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function post(string $uri, mixed $handler): Route
    {
        return $this->add(['POST'], $uri, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function put(string $uri, mixed $handler): Route
    {
        return $this->add(['PUT'], $uri, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function patch(string $uri, mixed $handler): Route
    {
        return $this->add(['PATCH'], $uri, $handler);
    }

    /**
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function delete(string $uri, mixed $handler): Route
    {
        return $this->add(['DELETE'], $uri, $handler);
    }

    /**
     * @param array{prefix?: string, middleware?: array<int, class-string>|class-string} $attributes
     */
    public function group(array $attributes, Closure $routes): void
    {
        $previous = $this->group;

        $this->group = [
            'prefix' => $previous['prefix'] . $this->normalize($attributes['prefix'] ?? ''),
            'middleware' => [...$previous['middleware'], ...(array) ($attributes['middleware'] ?? [])],
        ];

        $routes($this);

        $this->group = $previous;
    }

    /**
     * @throws NotFoundException|MethodNotAllowedException
     * @return array{route: Route, parameters: array<string, string>}
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $allowed = [];

        foreach ($this->routes as $route) {
            $parameters = $route->match($path);

            if ($parameters === null) {
                continue;
            }

            if (in_array($method, $route->methods(), true)) {
                return ['route' => $route, 'parameters' => $parameters];
            }

            $allowed = [...$allowed, ...$route->methods()];
        }

        if ($allowed !== []) {
            throw new MethodNotAllowedException(array_values(array_unique($allowed)));
        }

        throw new NotFoundException();
    }

    /**
     * Génère l'URL d'une route nommée.
     *
     * @param array<string, string|int> $parameters
     */
    public function url(string $name, array $parameters = []): string
    {
        $route = $this->findByName($name);

        if ($route === null) {
            throw new NotFoundException("Route nommée inconnue : {$name}");
        }

        return $route->url($parameters);
    }

    public function hasName(string $name): bool
    {
        return $this->findByName($name) !== null;
    }

    /**
     * @return array<int, Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    /**
     * L'index des noms est construit à la demande : les routes sont toutes
     * déclarées avant la première génération de lien.
     */
    private function findByName(string $name): ?Route
    {
        if ($this->named === []) {
            foreach ($this->routes as $route) {
                if ($route->name() !== null) {
                    $this->named[$route->name()] = $route;
                }
            }
        }

        return $this->named[$name] ?? null;
    }

    /**
     * @param array<int, string> $methods
     * @param array{0: class-string, 1: string}|callable $handler
     */
    private function add(array $methods, string $uri, mixed $handler): Route
    {
        $path = $this->group['prefix'] . $this->normalize($uri);

        $route = new Route($methods, $path === '' ? '/' : $path, $handler);

        if ($this->group['middleware'] !== []) {
            $route->setMiddleware($this->group['middleware']);
        }

        $this->routes[] = $route;
        $this->named = [];

        return $route;
    }

    private function normalize(string $uri): string
    {
        $uri = trim($uri, '/');

        return $uri === '' ? '' : '/' . $uri;
    }
}
