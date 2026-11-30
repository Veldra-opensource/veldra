<?php

declare(strict_types=1);

/**
 * Lanceur de tests minimal, partagé par `tests/run.php` (suite complète) et
 * `tests/run_one.php` (un fichier seul).
 *
 * PHPUnit sera branché dès que les dépendances de développement seront
 * installées ; en attendant, ce lanceur permet de vérifier le Core sans
 * dépendance réseau. Les cas de test sont écrits une fois et resteront
 * valables : seul l'appel aux assertions changera.
 */
final class TestRunner
{
    private int $passed = 0;

    /** @var array<int, string> */
    private array $failures = [];

    private string $suite = '';

    public function suite(string $name): void
    {
        $this->suite = $name;
        echo "\n\033[1m{$name}\033[0m\n";
    }

    public function assert(string $label, bool $result): void
    {
        if ($result) {
            ++$this->passed;
            echo "  \033[32m✓\033[0m {$label}\n";

            return;
        }

        $this->failures[] = "{$this->suite} → {$label}";
        echo "  \033[31m✗\033[0m {$label}\n";
    }

    public function same(string $label, mixed $expected, mixed $actual): void
    {
        $this->assert($label, $expected === $actual);
    }

    public function throws(string $label, string $exception, callable $callback): void
    {
        try {
            $callback();
            $this->assert($label, false);
        } catch (Throwable $thrown) {
            $this->assert($label, $thrown instanceof $exception);
        }
    }

    public function summary(): int
    {
        $failed = count($this->failures);

        echo "\n" . str_repeat('─', 60) . "\n";

        if ($failed === 0) {
            echo "\033[32m{$this->passed} tests réussis.\033[0m\n";

            return 0;
        }

        echo "\033[31m{$failed} échec(s), {$this->passed} réussis.\033[0m\n";

        foreach ($this->failures as $failure) {
            echo "  - {$failure}\n";
        }

        return 1;
    }
}
