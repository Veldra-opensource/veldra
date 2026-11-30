<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Log;

use Stringable;
use Throwable;

/**
 * Journalisation technique.
 *
 * Veldra applique une politique Zero Log utilisateur (SECURITY.md) :
 * ce journal enregistre uniquement les erreurs PHP, SQL et système. Il ne doit
 * jamais recevoir de pseudo, d'IP, de contenu utilisateur ni de donnée privée.
 *
 * La classe filtre activement les clés sensibles du contexte, mais ce filet de
 * sécurité ne dispense pas l'appelant de ne transmettre que du technique.
 */
final class Logger
{
    private const LEVELS = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3, 'critical' => 4];

    /**
     * Clés dont la valeur est masquée si elle atteint le journal par erreur.
     */
    private const REDACTED = [
        'password', 'password_confirmation', 'secret_code', 'secret_code_confirmation',
        'passkey', 'token', 'csrf_token', 'api_key', 'authorization', 'cookie',
        'username', 'pseudo', 'ip', 'ip_address', 'email', 'user_agent',
    ];

    private ?string $resolvedFile = null;

    public function __construct(
        private readonly string $directory,
        private readonly string $minimumLevel = 'error',
        private readonly int $retentionDays = 14,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string|Stringable $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string|Stringable $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string|Stringable $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string|Stringable $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function critical(string|Stringable $message, array $context = []): void
    {
        $this->log('critical', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function exception(Throwable $exception, array $context = []): void
    {
        $this->critical($exception->getMessage(), $context + [
            'exception' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string|Stringable $message, array $context = []): void
    {
        // « none » coupe tout journal applicatif (Zero Log strict en production).
        if ($this->minimumLevel === 'none' || (self::LEVELS[$level] ?? 0) < (self::LEVELS[$this->minimumLevel] ?? 3)) {
            return;
        }

        $line = sprintf(
            "[%s] %s: %s%s\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            strtoupper($level),
            (string) $message,
            $context === [] ? '' : ' ' . $this->encode($this->redact($context)),
        );

        $file = $this->file();

        if ($file !== null) {
            file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        }
    }

    /**
     * Supprime les journaux dépassant la rétention configurée.
     *
     * Les logs techniques doivent être limités dans le temps (SECURITY.md).
     */
    public function purge(): int
    {
        $threshold = time() - ($this->retentionDays * 86400);
        $removed = 0;

        foreach (glob($this->directory . '/*.log') ?: [] as $path) {
            if (filemtime($path) < $threshold && unlink($path)) {
                ++$removed;
            }
        }

        return $removed;
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function redact(array $context): array
    {
        $safe = [];

        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED, true)) {
                $safe[$key] = '[masqué]';
                continue;
            }

            $safe[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $safe;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function encode(array $context): string
    {
        return json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)
            ?: '{}';
    }

    private function file(): ?string
    {
        if ($this->resolvedFile !== null) {
            return $this->resolvedFile;
        }

        if (!is_dir($this->directory) && !mkdir($this->directory, 0o750, true) && !is_dir($this->directory)) {
            return null;
        }

        $path = $this->directory . '/atlas-' . gmdate('Y-m-d') . '.log';

        if (!file_exists($path)) {
            touch($path);
            chmod($path, 0o600);
        }

        return $this->resolvedFile = $path;
    }
}
