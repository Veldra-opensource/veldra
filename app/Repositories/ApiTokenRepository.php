<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Jetons d'API personnels.
 *
 * L'empreinte sert à l'authentification. Une copie chiffrée permet l'affichage.
 */
final class ApiTokenRepository extends Repository
{
    protected string $table = 'api_tokens';

    public function create(int $userId, string $name, #[SensitiveParameter] string $hash, string $prefix, ?string $ciphertext = null): int
    {
        return $this->insert([
            'user_id' => $userId,
            'name' => $name,
            'token_hash' => $hash,
            'prefix' => $prefix,
            'token_ciphertext' => $ciphertext,
        ]);
    }

    /**
     * Jetons actifs d'un membre.
     *
     * L'empreinte n'est jamais remontée : rien dans l'interface n'en a besoin.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeFor(int $userId): array
    {
        return $this->connection->select(
            'SELECT `id`, `name`, `prefix`, `created_at`, `token_ciphertext`
             FROM `api_tokens`
             WHERE `user_id` = :user_id AND `revoked_at` IS NULL
             ORDER BY `created_at` DESC',
            ['user_id' => $userId],
        );
    }

    public function countActiveFor(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `api_tokens` WHERE `user_id` = :user_id AND `revoked_at` IS NULL',
            ['user_id' => $userId],
        );
    }

    /**
     * Compte associé à un jeton présenté, s'il est encore valide.
     *
     * La recherche se fait sur l'empreinte, jamais sur le jeton lui-même.
     */
    public function userIdForHash(#[SensitiveParameter] string $hash): ?int
    {
        $id = $this->connection->scalar(
            'SELECT `user_id` FROM `api_tokens` WHERE `token_hash` = :hash AND `revoked_at` IS NULL LIMIT 1',
            ['hash' => $hash],
        );

        return $id === null ? null : (int) $id;
    }

    /**
     * Révoque un jeton.
     *
     * La ligne est conservée : la supprimer permettrait de recréer par hasard
     * un jeton identique, que l'unicité rejetterait sans explication.
     *
     * @return bool true si le jeton appartenait bien au membre.
     */
    public function revoke(int $id, int $userId): bool
    {
        return $this->connection->execute(
            'UPDATE `api_tokens` SET `revoked_at` = NOW(), `token_ciphertext` = NULL
             WHERE `id` = :id AND `user_id` = :user_id AND `revoked_at` IS NULL',
            ['id' => $id, 'user_id' => $userId],
        ) === 1;
    }
}
