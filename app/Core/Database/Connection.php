<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Database;

use AtlasTorrent\Core\Exceptions\DatabaseException;
use AtlasTorrent\Core\Log\Logger;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Connexion PDO à la base de données.
 *
 * Toutes les requêtes passent par des requêtes préparées à paramètres liés :
 * la concaténation SQL est interdite (SECURITY.md). L'émulation des requêtes
 * préparées est désactivée pour que le typage soit fait par le serveur MySQL et
 * non par le pilote.
 *
 * La connexion est ouverte paresseusement : une page qui n'interroge pas la base
 * n'ouvre pas de socket.
 */
final class Connection
{
    private ?PDO $pdo = null;

    private int $transactionLevel = 0;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly Logger $logger,
    ) {
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->connect();
    }

    /**
     * @param array<string|int, mixed> $bindings
     */
    public function statement(string $query, array $bindings = []): PDOStatement
    {
        try {
            $statement = $this->pdo()->prepare($query);
            $statement->execute($bindings);

            return $statement;
        } catch (PDOException $exception) {
            throw $this->wrap($exception);
        }
    }

    /**
     * @param array<string|int, mixed> $bindings
     * @return array<int, array<string, mixed>>
     */
    public function select(string $query, array $bindings = []): array
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $this->statement($query, $bindings)->fetchAll();

        return $rows;
    }

    /**
     * @param array<string|int, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $query, array $bindings = []): ?array
    {
        $row = $this->statement($query, $bindings)->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string|int, mixed> $bindings
     */
    public function scalar(string $query, array $bindings = []): mixed
    {
        $value = $this->statement($query, $bindings)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<string|int, mixed> $bindings
     * @return int Nombre de lignes affectées.
     */
    public function execute(string $query, array $bindings = []): int
    {
        return $this->statement($query, $bindings)->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Vide le pending list FULLTEXT InnoDB d'une table.
     *
     * InnoDB n'indexe pas les nouvelles lignes immédiatement : elles restent
     * dans un cache RAM jusqu'à ce que le seuil `innodb_ft_cache_size` soit
     * atteint ou que le serveur redémarre. En test, on force la fusion avec
     * `OPTIMIZE TABLE` après avoir activé le mode FULLTEXT-only — sans quoi
     * les tests qui insèrent puis cherchent aussitôt ne trouvent rien.
     *
     * Une connexion dédiée est ouverte pour ne pas interférer avec un curseur
     * éventuellement actif sur la connexion courante.
     *
     * N'appeler qu'en environnement de test, jamais en production.
     */
    public function flushFulltextIndex(string $table): void
    {
        $pdo = new \PDO($this->dsn(), $this->stringOption('username'), $this->stringOption('password'), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]);
        $pdo->exec('SET GLOBAL innodb_optimize_fulltext_only = ON');
        // OPTIMIZE TABLE renvoie un jeu de résultats ; on le vide avant le
        // prochain appel pour éviter l'erreur « unbuffered queries active ».
        $pdo->query('OPTIMIZE TABLE `' . $table . '`')?->fetchAll();
        $pdo->exec('SET GLOBAL innodb_optimize_fulltext_only = OFF');
    }

    /**
     * Exécute un callback dans une transaction, avec support de l'imbrication
     * via points de sauvegarde.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->beginTransaction();

        try {
            $result = $callback($this);
            $this->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->rollBack();

            throw $exception;
        }
    }

    public function beginTransaction(): void
    {
        if ($this->transactionLevel === 0) {
            $this->pdo()->beginTransaction();
        } else {
            $this->pdo()->exec('SAVEPOINT trans' . $this->transactionLevel);
        }

        ++$this->transactionLevel;
    }

    public function commit(): void
    {
        if ($this->transactionLevel === 0) {
            return;
        }

        --$this->transactionLevel;

        if ($this->transactionLevel === 0) {
            $this->pdo()->commit();
        } else {
            $this->pdo()->exec('RELEASE SAVEPOINT trans' . $this->transactionLevel);
        }
    }

    public function rollBack(): void
    {
        if ($this->transactionLevel === 0) {
            return;
        }

        --$this->transactionLevel;

        if ($this->transactionLevel === 0) {
            $this->pdo()->rollBack();
        } else {
            $this->pdo()->exec('ROLLBACK TO SAVEPOINT trans' . $this->transactionLevel);
        }
    }

    private function connect(): PDO
    {
        try {
            return new PDO($this->dsn(), $this->stringOption('username'), $this->stringOption('password'), $this->options());
        } catch (PDOException $exception) {
            throw $this->wrap($exception);
        }
    }

    private function dsn(): string
    {
        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->stringOption('host', '127.0.0.1'),
            (int) ($this->config['port'] ?? 3306),
            $this->stringOption('database'),
            $this->stringOption('charset', 'utf8mb4'),
        );
    }

    /**
     * @return array<int, mixed>
     */
    private function options(): array
    {
        $offset = date('P');

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => (int) ($this->config['timeout'] ?? 5),
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '{$offset}'",
        ];

        // TLS entre PHP et MySQL (SECURITY.md). Sans CA fourni, la connexion
        // reste en clair : à réserver au poste de développement local.
        $ca = $this->stringOption('ssl_ca');

        if ($ca !== '') {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = (bool) ($this->config['ssl_verify'] ?? true);
        }

        return $options;
    }

    private function stringOption(string $key, string $default = ''): string
    {
        $value = $this->config[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * Neutralise l'exception PDO : son message expose la requête, le schéma et
     * parfois les identifiants. Le détail va dans les logs techniques, jamais
     * dans la réponse HTTP.
     */
    private function wrap(PDOException $exception): DatabaseException
    {
        $this->logger->error('Erreur base de données', [
            'code' => $exception->getCode(),
            'message' => $exception->getMessage(),
        ]);

        return new DatabaseException('Erreur base de données.', 0, $exception);
    }
}
