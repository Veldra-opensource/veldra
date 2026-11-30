<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Secrets d'authentification d'un compte.
 *
 * Séparé de UserRepository à dessein : les hachages et la clé d'announce ne
 * doivent jamais transiter par le dépôt généraliste, dont les lectures
 * alimentent les vues. Chaque méthode ici est destinée à un service
 * d'authentification, et à lui seul.
 *
 * Un compte fermé (`deleted_at`) est invisible ici : il ne peut plus
 * s'authentifier, même si ses anciens secrets refaisaient surface.
 *
 * La forme canonique du pseudo reste définie par UserRepository : elle porte
 * l'unicité des comptes, elle n'a pas à exister en deux exemplaires.
 */
final class UserCredentialRepository extends Repository
{
    protected string $table = 'users';

    /**
     * Charge les éléments nécessaires à la vérification des identifiants.
     *
     * Retourne les hachages : réservé au service d'authentification.
     *
     * @return array{id: int, username: string, password_hash: string, secret_code_hash: string, restriction_level: int}|null
     */
    public function findCredentials(string $username): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT `id`, `username`, `password_hash`, `secret_code_hash`, `restriction_level`
             FROM `users` WHERE `username_canonical` = :u AND `deleted_at` IS NULL LIMIT 1',
            ['u' => UserRepository::canonicalize($username)],
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'password_hash' => (string) $row['password_hash'],
            'secret_code_hash' => (string) $row['secret_code_hash'],
            'restriction_level' => (int) $row['restriction_level'],
        ];
    }

    /**
     * Hachages d'un compte connu par son identifiant.
     *
     * Sert aux opérations sensibles depuis les réglages, où le pseudo n'a pas
     * à être ressaisi.
     *
     * @return array{id: int, password_hash: string, secret_code_hash: string}|null
     */
    public function findCredentialsById(int $userId): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT `id`, `password_hash`, `secret_code_hash`
             FROM `users` WHERE `id` = :id AND `deleted_at` IS NULL LIMIT 1',
            ['id' => $userId],
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'password_hash' => (string) $row['password_hash'],
            'secret_code_hash' => (string) $row['secret_code_hash'],
        ];
    }

    /**
     * Remplace la clé d'announce.
     */
    public function updatePasskey(int $userId, #[SensitiveParameter] string $passkey): void
    {
        $this->connection->execute(
            'UPDATE `users` SET `passkey` = :passkey WHERE `id` = :id',
            ['passkey' => $passkey, 'id' => $userId],
        );
    }

    /**
     * Remplace un hachage devenu obsolète, sans intervention de l'utilisateur.
     */
    public function updatePasswordHash(int $userId, #[SensitiveParameter] string $hash): void
    {
        $this->connection->execute(
            'UPDATE `users` SET `password_hash` = :h WHERE `id` = :id',
            ['h' => $hash, 'id' => $userId],
        );
    }

    public function updateSecretCodeHash(int $userId, #[SensitiveParameter] string $hash): void
    {
        $this->connection->execute(
            'UPDATE `users` SET `secret_code_hash` = :h WHERE `id` = :id',
            ['h' => $hash, 'id' => $userId],
        );
    }

    public function passkey(int $userId): ?string
    {
        $value = $this->connection->scalar(
            'SELECT `passkey` FROM `users` WHERE `id` = :id',
            ['id' => $userId],
        );

        return $value === null ? null : (string) $value;
    }
}
