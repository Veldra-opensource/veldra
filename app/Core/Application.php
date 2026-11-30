<?php

declare(strict_types=1);

namespace AtlasTorrent\Core;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Pipeline;
use AtlasTorrent\Core\Http\RedirectResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Core\Routing\Router;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use Throwable;

/**
 * Noyau de l'application web.
 *
 * Assemble la requête, la route, la pile de middlewares et le contrôleur, puis
 * transforme toute exception en réponse HTTP. Il ne contient aucune logique
 * métier : c'est un aiguilleur.
 */
final class Application
{
    /** @var array<int, class-string> Middlewares traversés par toutes les requêtes. */
    private array $globalMiddleware = [];

    public function __construct(
        private readonly Container $container,
        private readonly Router $router,
        private readonly Config $config,
        private readonly Logger $logger,
        private readonly string $basePath,
    ) {
    }

    public function basePath(string $relative = ''): string
    {
        return $this->basePath . ($relative === '' ? '' : '/' . ltrim($relative, '/'));
    }

    /**
     * @param array<int, class-string> $middleware
     */
    public function setGlobalMiddleware(array $middleware): void
    {
        $this->globalMiddleware = $middleware;
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->dispatch($request);
        } catch (Throwable $exception) {
            return $this->renderException($request, $exception);
        }
    }

    /**
     * Les middlewares globaux s'exécutent **avant** la résolution de route.
     *
     * Sans cela, une route inexistante répondrait 404 tandis qu'une route
     * existante redirigerait vers la connexion : l'écart suffit à cartographier
     * le site sans compte. Le verrou d'authentification doit donc s'appliquer
     * quelle que soit l'existence de la route.
     */
    private function dispatch(Request $request): Response
    {
        $this->container->instance(Request::class, $request);

        return (new Pipeline($this->container))
            ->through($this->globalMiddleware)
            ->send($request, fn (Request $request): Response => $this->route($request));
    }

    private function route(Request $request): Response
    {
        $match = $this->router->match($request->method(), $request->path());
        $request = $request->withRouteParameters($match['parameters']);

        $this->container->instance(Request::class, $request);

        return (new Pipeline($this->container))
            ->through($match['route']->middleware())
            ->send($request, function (Request $request) use ($match): Response {
                $handler = $match['route']->handler();

                if (is_callable($handler)) {
                    return $this->toResponse($handler($request));
                }

                [$class, $method] = $handler;

                return $this->toResponse(
                    $this->container->call(
                        $this->container->make($class),
                        $method,
                        $match['parameters'] + ['request' => $request],
                    )
                );
            });
    }

    private function toResponse(mixed $result): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            is_string($result) => Response::html($result),
            $result === null => Response::noContent(),
            default => new JsonResponse($result),
        };
    }

    /**
     * Transforme une exception en réponse.
     *
     * En production, seules les exceptions HTTP exposent leur message : une
     * erreur interne ne doit jamais révéler de chemin serveur, de requête SQL
     * ni de détail d'implémentation (SECURITY.md).
     */
    private function renderException(Request $request, Throwable $exception): Response
    {
        $isHttp = $exception instanceof HttpException;
        $status = $isHttp ? $exception->status() : 500;

        if (!$isHttp || $status >= 500) {
            $this->logger->exception($exception);
        }

        $message = $isHttp && $exception->getMessage() !== ''
            ? $exception->getMessage()
            : $this->defaultMessage($status);

        if ($request->expectsJson()) {
            $payload = ['message' => $message];

            if ($exception instanceof ValidationException) {
                $payload['errors'] = $exception->errors();
            }

            return new JsonResponse($payload, $status, $isHttp ? $exception->headers() : []);
        }

        // Une saisie invalide n'est pas une panne : l'utilisateur doit revenir à
        // son formulaire avec des messages lisibles, jamais tomber sur une page
        // d'erreur (UI.md : « toujours expliquer les erreurs »).
        if ($exception instanceof ValidationException) {
            return $this->redirectWithErrors($request, $exception);
        }

        return $this->errorPage($status, $message, $exception)
            ->withHeaders($isHttp ? $exception->headers() : []);
    }

    /**
     * Renvoie l'utilisateur à son formulaire, erreurs et saisie conservées.
     *
     * La saisie est réaffichée à l'exception de tout ce qui ressemble à un
     * secret : un mot de passe ou un code ne doit jamais repartir vers le
     * navigateur ni transiter par la session (SECURITY.md).
     */
    private function redirectWithErrors(Request $request, ValidationException $exception): Response
    {
        try {
            /** @var SessionStore $session */
            $session = $this->container->make(SessionStore::class);

            $session->flash('errors', $exception->errors());
            $session->flash('old', $this->withoutSecrets($request->all()));

            $first = $exception->errors()[array_key_first($exception->errors())][0] ?? $exception->getMessage();
            $session->flash('alert', ['type' => 'danger', 'message' => $first]);
        } catch (Throwable $failure) {
            $this->logger->exception($failure);
        }

        return new RedirectResponse($this->formUrl($request));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function withoutSecrets(array $input): array
    {
        $secret = static fn (string $key): bool => (bool) preg_match(
            '/(password|secret|token|passkey|code)/i',
            $key,
        );

        return array_filter(
            $input,
            static fn (string $key): bool => !$secret($key),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * URL du formulaire à réafficher.
     *
     * Les formulaires du site postent vers leur propre URL : renvoyer sur le
     * même chemin est donc correct, et évite de suivre un Referer que le client
     * contrôle — ce qui ouvrirait une redirection arbitraire.
     */
    private function formUrl(Request $request): string
    {
        return $request->path();
    }

    private function errorPage(int $status, string $message, Throwable $exception): Response
    {
        $debug = (bool) $this->config->get('app.debug', false);

        try {
            /** @var View $view */
            $view = $this->container->make(View::class);
            $template = $view->exists("errors.{$status}") ? "errors.{$status}" : 'errors.generic';

            return Response::html($view->render($template, [
                'status' => $status,
                'message' => $message,
                'hideStatus' => $exception instanceof ForbiddenException && $exception->hideStatus(),
                // La trace ne sert qu'à corriger les pannes (5xx) : une 404, un
                // 403 ou un 429 sont des réponses attendues, elles ne doivent
                // jamais révéler le fonctionnement interne — même en debug.
                'trace' => $debug && $status >= 500 ? $this->tracePreview($exception) : null,
            ]), $status);
        } catch (Throwable) {
            // Le rendu de la page d'erreur a lui-même échoué : on répond en
            // texte brut plutôt que de boucler.
            return new Response($message, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    /**
     * Aperçu de l'exception pour l'écran de développement.
     *
     * La trace complète ne doit jamais atteindre le navigateur telle quelle :
     * elle contient les chemins absolus du système (ex. /home/…/AtlasTorrent),
     * qui fuiteraient l'arborescence de la machine. Le préfixe de l'application
     * est remplacé par `{APP}` : fichier et ligne restent lisibles pour
     * corriger, sans exposer le dossier personnel. La trace brute, elle, reste
     * dans les logs techniques (SECURITY.md).
     */
    private function tracePreview(Throwable $exception): string
    {
        $raw = $exception::class . ': ' . $exception->getMessage() . "\n\n" . $exception->getTraceAsString();

        return str_replace($this->basePath, '{APP}', $raw);
    }

    private function defaultMessage(int $status): string
    {
        return match ($status) {
            403 => 'Accès refusé.',
            404 => 'Page introuvable.',
            405 => 'Méthode non autorisée.',
            419 => 'Votre session a expiré. Rechargez la page et réessayez.',
            429 => 'Trop de tentatives. Réessayez plus tard.',
            default => 'Une erreur est survenue. Réessayez dans un instant.',
        };
    }
}
