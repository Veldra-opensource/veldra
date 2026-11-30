<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Database;

/**
 * Repository de base.
 *
 * Seule couche autorisée à parler SQL (ARCHITECTURE.md). Les identifiants de
 * table et de colonne proviennent exclusivement du code — jamais d'une entrée
 * utilisateur — et les valeurs passent toujours par des paramètres liés.
 */
abstract class Repository
{
    /** Nom de la table gérée. */
    protected string $table = '';

    /** Clé primaire. */
    protected string $primaryKey = 'id';

    public function __construct(protected readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->connection->selectOne(
            "SELECT * FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id LIMIT 1",
            ['id' => $id],
        );
    }

    /**
     * @param array<string, mixed> $criteria Colonnes du code, valeurs liées.
     * @return array<string, mixed>|null
     */
    public function findBy(array $criteria): ?array
    {
        if ($criteria === []) {
            return null;
        }

        return $this->connection->selectOne(
            "SELECT * FROM `{$this->table}` WHERE {$this->whereClause($criteria)} LIMIT 1",
            $criteria,
        );
    }

    /**
     * @param array<string, mixed> $criteria
     * @return array<int, array<string, mixed>>
     */
    public function all(array $criteria = [], ?string $orderBy = null, int $limit = 0, int $offset = 0): array
    {
        $query = "SELECT * FROM `{$this->table}`";

        if ($criteria !== []) {
            $query .= ' WHERE ' . $this->whereClause($criteria);
        }

        if ($orderBy !== null) {
            $query .= ' ORDER BY ' . $orderBy;
        }

        if ($limit > 0) {
            $query .= sprintf(' LIMIT %d OFFSET %d', $limit, max(0, $offset));
        }

        return $this->connection->select($query, $criteria);
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function count(array $criteria = []): int
    {
        $query = "SELECT COUNT(*) FROM `{$this->table}`";

        if ($criteria !== []) {
            $query .= ' WHERE ' . $this->whereClause($criteria);
        }

        return (int) $this->connection->scalar($query, $criteria);
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function exists(array $criteria): bool
    {
        return $this->count($criteria) > 0;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return int Identifiant inséré.
     */
    public function insert(array $attributes): int
    {
        $columns = array_keys($attributes);

        $query = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $this->table,
            implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns)),
            implode(', ', array_map(static fn (string $c): string => ":{$c}", $columns)),
        );

        $this->connection->execute($query, $attributes);

        return $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $attributes
     * @return int Lignes affectées.
     */
    public function update(int $id, array $attributes): int
    {
        if ($attributes === []) {
            return 0;
        }

        $assignments = implode(', ', array_map(
            static fn (string $c): string => "`{$c}` = :{$c}",
            array_keys($attributes),
        ));

        return $this->connection->execute(
            "UPDATE `{$this->table}` SET {$assignments} WHERE `{$this->primaryKey}` = :__id",
            $attributes + ['__id' => $id],
        );
    }

    /**
     * @return int Lignes affectées.
     */
    public function delete(int $id): int
    {
        return $this->connection->execute(
            "DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id",
            ['id' => $id],
        );
    }

    /**
     * @param array<string, mixed> $criteria
     */
    private function whereClause(array $criteria): string
    {
        return implode(' AND ', array_map(
            static fn (string $column): string => "`{$column}` = :{$column}",
            array_keys($criteria),
        ));
    }
}
