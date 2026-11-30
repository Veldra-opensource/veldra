<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Http;

/**
 * Réponse HTTP sortante.
 *
 * Immuable : chaque modificateur retourne une nouvelle instance, ce qui évite
 * qu'un middleware altère silencieusement la réponse d'un autre.
 */
class Response
{
    /** @var array<string, string> */
    protected array $headers = [];

    /** @var array<int, array{name: string, value: string, options: array<string, mixed>}> */
    protected array $cookies = [];

    public function __construct(
        protected string $content = '',
        protected int $status = 200,
        array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            $this->headers[strtolower((string) $name)] = (string) $value;
        }
    }

    public static function html(string $content, int $status = 200): self
    {
        return new self($content, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function content(): string
    {
        return $this->content;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function withStatus(int $status): static
    {
        $clone = clone $this;
        $clone->status = $status;

        return $clone;
    }

    public function withHeader(string $name, string $value): static
    {
        $clone = clone $this;
        $clone->headers[strtolower($name)] = $value;

        return $clone;
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): static
    {
        $clone = clone $this;

        foreach ($headers as $name => $value) {
            $clone->headers[strtolower($name)] = $value;
        }

        return $clone;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function withCookie(string $name, string $value, array $options = []): static
    {
        $clone = clone $this;
        $clone->cookies[] = ['name' => $name, 'value' => $value, 'options' => $options];

        return $clone;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($this->normalizeHeaderName($name) . ': ' . $value, true);
            }

            foreach ($this->cookies as $cookie) {
                setcookie($cookie['name'], $cookie['value'], $cookie['options']);
            }
        }

        echo $this->content;
    }

    private function normalizeHeaderName(string $name): string
    {
        return implode('-', array_map(ucfirst(...), explode('-', $name)));
    }
}
