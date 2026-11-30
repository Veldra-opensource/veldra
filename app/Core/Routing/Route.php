<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Routing;

/**
 * Définition d'une route.
 *
 * Le motif accepte des segments nommés (`/torrents/{id}`) avec contrainte
 * optionnelle (`/torrents/{id:\d+}`). Sans contrainte, un segment ne traverse
 * jamais un slash : le motif reste ancré et non ambigu.
 */
final class Route
{
    private const SEGMENT_PATTERN = '#\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^{}]+))?\}#';

    /** @var array<int, class-string> */
    private array $middleware = [];

    private ?string $name = null;

    private string $compiled;

    /** @var array<int, string> */
    private array $parameterNames = [];

    /**
     * @param array<int, string> $methods
     * @param array{0: class-string, 1: string}|callable $handler
     */
    public function __construct(
        private readonly array $methods,
        private readonly string $uri,
        private readonly mixed $handler,
    ) {
        $this->compiled = $this->compile($uri);
    }

    /**
     * @return array<int, string>
     */
    public function methods(): array
    {
        return $this->methods;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * @return array{0: class-string, 1: string}|callable
     */
    public function handler(): mixed
    {
        return $this->handler;
    }

    public function name(): ?string
    {
        return $this->name;
    }

    /**
     * @return array<int, class-string>
     */
    public function middleware(): array
    {
        return $this->middleware;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * @param array<int, class-string>|class-string $middleware
     */
    public function setMiddleware(array|string $middleware): self
    {
        $this->middleware = array_values(array_unique(
            [...$this->middleware, ...(array) $middleware]
        ));

        return $this;
    }

    /**
     * @return array<string, string>|null Paramètres extraits, ou null si l'URI ne correspond pas.
     */
    public function match(string $path): ?array
    {
        if (preg_match($this->compiled, $path, $matches) !== 1) {
            return null;
        }

        $parameters = [];

        foreach ($this->parameterNames as $parameter) {
            if (isset($matches[$parameter])) {
                $parameters[$parameter] = $matches[$parameter];
            }
        }

        return $parameters;
    }

    /**
     * Reconstruit l'URI à partir de paramètres nommés (génération de liens).
     *
     * @param array<string, string|int> $parameters
     */
    public function url(array $parameters = []): string
    {
        return (string) preg_replace_callback(
            self::SEGMENT_PATTERN,
            static fn (array $m): string => (string) ($parameters[$m[1]] ?? ''),
            $this->uri,
        );
    }

    private function compile(string $uri): string
    {
        $pattern = (string) preg_replace_callback(
            self::SEGMENT_PATTERN,
            function (array $matches): string {
                $this->parameterNames[] = $matches[1];
                $constraint = $matches[2] ?? '[^/]+';

                return sprintf('(?P<%s>%s)', $matches[1], $constraint);
            },
            $uri,
        );

        return '#^' . $pattern . '$#u';
    }
}
