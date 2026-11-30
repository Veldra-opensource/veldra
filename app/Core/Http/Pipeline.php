<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

use AtlasTorrent\Core\Container;
use Closure;

/**
 * Fait traverser la requête à une pile de middlewares avant d'atteindre le contrôleur.
 *
 * Les middlewares s'exécutent dans l'ordre déclaré à l'aller, et dans l'ordre
 * inverse au retour — ce qui permet à un middleware d'agir sur la réponse.
 */
final class Pipeline
{
    /** @var array<int, class-string<Middleware>> */
    private array $middleware = [];

    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param array<int, class-string<Middleware>> $middleware
     */
    public function through(array $middleware): self
    {
        $clone = clone $this;
        $clone->middleware = $middleware;

        return $clone;
    }

    /**
     * @param Closure(Request): Response $destination
     */
    public function send(Request $request, Closure $destination): Response
    {
        $next = array_reduce(
            array_reverse($this->middleware),
            fn (Closure $carry, string $class): Closure => function (Request $request) use ($carry, $class): Response {
                /** @var Middleware $instance */
                $instance = $this->container->make($class);

                return $instance->handle($request, $carry);
            },
            $destination,
        );

        return $next($request);
    }
}
