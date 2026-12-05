<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/**
 * Requête HTTP entrante.
 *
 * Toute donnée exposée ici est **non fiable** (SECURITY.md) : elle doit être
 * validée avant usage et échappée avant affichage. Aucune méthode de cette
 * classe ne nettoie les valeurs — c'est le rôle du Validator et de la vue.
 */
final class Request
{
    /** @var array<string, string> */
    private array $routeParameters = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $server
     * @param array<string, string> $cookies
     * @param array<string, mixed> $files
     */
    private function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly array $server,
        private readonly array $cookies,
        private readonly array $files,
    ) {
    }

    public static function capture(): self
    {
        return new self(
            self::resolveMethod(),
            self::resolvePath(),
            $_GET,
            self::resolveBody(),
            $_SERVER,
            $_COOKIE,
            $_FILES,
        );
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $server
     */
    public static function create(
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        array $server = [],
    ): self {
        return new self(strtoupper($method), $path, $query, $body, $server, [], []);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    /**
     * Entrée castée en chaîne, avec les octets nuls retirés.
     *
     * Ne remplace pas la validation : c'est une commodité pour les champs texte.
     */
    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key);

        if (!is_scalar($value)) {
            return $default;
        }

        return str_replace("\0", '', (string) $value);
    }

    public function integer(string $key, ?int $default = null): ?int
    {
        $value = $this->input($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body) || array_key_exists($key, $this->query);
    }

    public function filled(string $key): bool
    {
        $value = $this->input($key);

        return $value !== null && $value !== '' && $value !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->query + $this->body;
    }

    /**
     * @param array<int, string> $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    public function cookie(string $key, ?string $default = null): ?string
    {
        $value = $this->cookies[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) ? $file : null;
    }

    /**
     * Fichiers d'un champ multiple, un tableau par fichier.
     *
     * PHP range `<input name="x[]" multiple>` par propriété (`name` contient
     * tous les noms, `tmp_name` tous les chemins) plutôt que par fichier. Cette
     * forme est inexploitable telle quelle : on la transpose une fois ici,
     * plutôt qu'à chaque appelant.
     *
     * @return array<int, array<string, mixed>>
     */
    public function files(string $key): array
    {
        $entree = $this->files[$key] ?? null;

        if (!is_array($entree) || !isset($entree['tmp_name'])) {
            return [];
        }

        // Champ simple : une seule entrée, déjà à la bonne forme.
        if (!is_array($entree['tmp_name'])) {
            return [$entree];
        }

        $fichiers = [];

        foreach (array_keys($entree['tmp_name']) as $index) {
            $fichier = [];

            foreach ($entree as $propriete => $valeurs) {
                $fichier[$propriete] = is_array($valeurs) ? ($valeurs[$index] ?? null) : $valeurs;
            }

            $fichiers[] = $fichier;
        }

        return $fichiers;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . str_replace('-', '_', strtoupper($name));
        $value = $this->server[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Adresse de l'appelant.
     *
     * Usage strictement limité à la limitation de tentatives, où elle est
     * immédiatement réduite à une empreinte volatile (voir LoginThrottle).
     * Elle ne doit jamais être stockée, journalisée ni associée à un compte
     * (politique Zero Log, SECURITY.md).
     *
     * Les en-têtes de proxy ne sont lus que si la connexion vient d'un des
     * proxys de confiance donnés (voir ClientIp) : ailleurs, ils sont
     * falsifiables et permettraient de contourner la limitation.
     *
     * @param list<string> $trustedProxies Adresses ou plages CIDR.
     */
    public function clientAddress(array $trustedProxies = []): ?string
    {
        $address = $this->server['REMOTE_ADDR'] ?? null;

        if (!is_string($address) || $address === '') {
            return null;
        }

        return ClientIp::resolve(
            $address,
            $this->header('X-Forwarded-For'),
            $this->header('CF-Connecting-IP'),
            $trustedProxies,
        );
    }

    public function isSecure(): bool
    {
        return ($this->server['HTTPS'] ?? '') !== ''
            && strtolower((string) $this->server['HTTPS']) !== 'off';
    }

    public function expectsJson(): bool
    {
        $accept = $this->header('Accept') ?? '';

        return str_contains($accept, 'application/json')
            || $this->header('X-Requested-With') === 'XMLHttpRequest';
    }

    /**
     * @param array<string, string> $parameters
     */
    public function withRouteParameters(array $parameters): self
    {
        $clone = clone $this;
        $clone->routeParameters = $parameters;

        return $clone;
    }

    public function route(string $key, ?string $default = null): ?string
    {
        return $this->routeParameters[$key] ?? $default;
    }

    /**
     * @return array<string, string>
     */
    public function routeParameters(): array
    {
        return $this->routeParameters;
    }

    private static function resolveMethod(): string
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        // Les navigateurs ne savent poster qu'en GET/POST : les formulaires
        // PUT/PATCH/DELETE passent par un champ caché _method.
        if ($method === 'POST' && isset($_POST['_method'])) {
            $override = strtoupper((string) $_POST['_method']);

            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $override;
            }
        }

        return $method;
    }

    private static function resolvePath(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);

        return '/' . trim(is_string($path) ? $path : '/', '/');
    }

    /**
     * @return array<string, mixed>
     */
    private static function resolveBody(): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');

        if (!str_contains($contentType, 'application/json')) {
            return $_POST;
        }

        $decoded = json_decode((string) file_get_contents('php://input'), true);

        return is_array($decoded) ? $decoded : [];
    }
}
