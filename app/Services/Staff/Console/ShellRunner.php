<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff\Console;

/**
 * Exécute une commande du propriétaire, sur le serveur web ou par SSH.
 *
 * La commande est volontairement libre : c'est l'objet de la console. Les
 * arguments passent par un tableau à `proc_open`, sans shell intermédiaire de
 * notre côté, pour que le nom de la cible ou les options SSH ne puissent pas
 * être détournés. La durée et la taille de la sortie sont bornées : une
 * commande qui ne rend pas la main ne bloque pas un worker PHP indéfiniment.
 */
final class ShellRunner
{
    /** Sortie conservée au plus, stdout et stderr confondus. */
    public const MAX_OUTPUT_BYTES = 262_144;

    public function __construct(
        private readonly string $workingDirectory,
        private readonly int $timeoutSeconds,
    ) {
    }

    public static function available(): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return function_exists('proc_open') && !in_array('proc_open', $disabled, true);
    }

    /**
     * @param list<string> $argv Programme et arguments, sans interprétation.
     * @return array{exit: int|null, output: string, timed_out: bool, truncated: bool, duration_ms: int}
     */
    public function run(array $argv): array
    {
        $started = hrtime(true);

        if (!self::available()) {
            return $this->result(null, 'proc_open est désactivé sur ce serveur (disable_functions).', false, false, $started);
        }

        $process = proc_open(
            $argv,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->workingDirectory,
        );

        if (!is_resource($process)) {
            return $this->result(null, 'Impossible de lancer la commande.', false, false, $started);
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $output = '';
        $truncated = false;
        $timedOut = false;
        $deadline = microtime(true) + $this->timeoutSeconds;
        $open = [$pipes[1], $pipes[2]];

        while ($open !== []) {
            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                $timedOut = true;
                break;
            }

            $read = $open;
            $write = null;
            $except = null;
            $seconds = (int) $remaining;

            if (stream_select($read, $write, $except, $seconds, (int) (($remaining - $seconds) * 1_000_000)) === false) {
                break;
            }

            foreach ($read as $stream) {
                $chunk = fread($stream, 8192);

                if ($chunk === false || ($chunk === '' && feof($stream))) {
                    $open = array_values(array_filter($open, static fn ($s): bool => $s !== $stream));
                    continue;
                }

                // On continue de lire au-delà de la limite pour vider les
                // tuyaux : un processus bloqué en écriture ne finirait jamais.
                if (strlen($output) < self::MAX_OUTPUT_BYTES) {
                    $output .= $chunk;
                } else {
                    $truncated = true;
                }
            }
        }

        if ($timedOut) {
            $this->kill($process);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        if (strlen($output) > self::MAX_OUTPUT_BYTES) {
            $output = substr($output, 0, self::MAX_OUTPUT_BYTES);
            $truncated = true;
        }

        return $this->result($timedOut ? null : $exit, $output, $timedOut, $truncated, $started);
    }

    /**
     * Tue le processus et ses enfants directs : tuer le seul shell laisserait
     * tourner la commande qu'il a lancée.
     *
     * @param resource $process
     */
    private function kill($process): void
    {
        $pid = (int) (proc_get_status($process)['pid'] ?? 0);

        if ($pid > 0) {
            $pkill = proc_open(['pkill', '-KILL', '-P', (string) $pid], [], $unused);

            if (is_resource($pkill)) {
                proc_close($pkill);
            }
        }

        proc_terminate($process, 9);
    }

    /**
     * @return array{exit: int|null, output: string, timed_out: bool, truncated: bool, duration_ms: int}
     */
    private function result(?int $exit, string $output, bool $timedOut, bool $truncated, int|float $started): array
    {
        return [
            'exit' => $exit,
            'output' => mb_convert_encoding($output, 'UTF-8', 'UTF-8'),
            'timed_out' => $timedOut,
            'truncated' => $truncated,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ];
    }
}
