<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff\Console;

use AtlasTorrent\Core\Database\Connection;
use PDO;
use Throwable;

/**
 * Console MySQL du propriétaire.
 *
 * Exception assumée à la règle des requêtes préparées : la requête est le
 * texte saisi par le propriétaire lui-même, rien n'y est concaténé. Elle passe
 * par une connexion à part (compte de migration par défaut) et jamais par le
 * journal : PDO est utilisé directement pour qu'aucune requête ni aucune donnée
 * n'atterrisse dans les logs techniques (Zero Log).
 */
final class SqlConsole
{
    /** Lignes affichées au plus. */
    public const MAX_ROWS = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly int $timeoutSeconds,
    ) {
    }

    /**
     * @return array{columns: list<string>, rows: list<list<string|null>>, affected: int|null, truncated: bool, error: string|null, duration_ms: int}
     */
    public function run(string $sql): array
    {
        $started = hrtime(true);
        $result = ['columns' => [], 'rows' => [], 'affected' => null, 'truncated' => false, 'error' => null, 'duration_ms' => 0];

        try {
            $pdo = $this->connection->pdo();
            // Borne côté serveur pour les SELECT (MariaDB, puis MySQL).
            $this->tryExec($pdo, 'SET SESSION max_statement_time = ' . $this->timeoutSeconds);
            $this->tryExec($pdo, 'SET SESSION max_execution_time = ' . ($this->timeoutSeconds * 1000));

            $statement = $pdo->query($sql);

            if ($statement === false) {
                $result['error'] = 'La requête a échoué.';
            } elseif ($statement->columnCount() > 0) {
                for ($i = 0; $i < $statement->columnCount(); ++$i) {
                    $result['columns'][] = (string) ($statement->getColumnMeta($i)['name'] ?? ('col' . $i));
                }

                while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                    if (count($result['rows']) >= self::MAX_ROWS) {
                        $result['truncated'] = true;
                        break;
                    }

                    $result['rows'][] = array_map(
                        static fn (mixed $value): ?string => $value === null ? null : mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8'),
                        $row,
                    );
                }

                $statement->closeCursor();
            } else {
                $result['affected'] = $statement->rowCount();
            }
        } catch (Throwable $exception) {
            // Le propriétaire a besoin du message exact pour corriger sa
            // requête ; il n'est ni journalisé ni montré à personne d'autre.
            $result['error'] = $exception->getMessage();
        }

        $result['duration_ms'] = (int) ((hrtime(true) - $started) / 1_000_000);

        return $result;
    }

    private function tryExec(PDO $pdo, string $sql): void
    {
        try {
            $pdo->exec($sql);
        } catch (Throwable) {
            // Variable inconnue de ce moteur : sans conséquence.
        }
    }
}
