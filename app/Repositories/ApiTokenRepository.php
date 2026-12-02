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

    /**
     * @param string $scopes Portées séparées par des virgules (voir ApiTokenService).
     */
    public function create(
        int $userId,
        string $name,
        #[SensitiveParameter] string $hash,
        string $prefix,
        ?string $ciphertext = null,
        string $scopes = '',
    ): int {
        return $this->insert([
            'user_id' => $userId,
            'name' => $name,
            'token_hash' => $hash,
            'prefix' => $prefix,
            'scopes' => $scopes,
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
            'SELECT `id`, `name`, `prefix`, `scopes`, `created_at`, `token_ciphertext`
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
     * Compte et portées d'un jeton présenté, s'il est encore valide.
     *
     * @return array{user_id: int, scopes: string}|null
     */
    public function activeByHash(#[SensitiveParameter] string $hash): ?array
    {
        $row = $this->connection->selectOne(
            'SELECT `user_id`, `scopes` FROM `api_tokens`
             WHERE `token_hash` = :hash AND `revoked_at` IS NULL LIMIT 1',
            ['hash' => $hash],
        );

        return $row === null ? null : ['user_id' => (int) $row['user_id'], 'scopes' => (string) $row['scopes']];
    }

    /**
     * Remplace les portées d'un jeton actif du membre.
     *
     * @return bool true si le jeton appartenait bien au membre.
     */
    public function updateScopes(int $id, int $userId, string $scopes): bool
    {
        $this->connection->execute(
            'UPDATE `api_tokens` SET `scopes` = :scopes
             WHERE `id` = :id AND `user_id` = :user_id AND `revoked_at` IS NULL',
            ['scopes' => $scopes, 'id' => $id, 'user_id' => $userId],
        );

        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `api_tokens` WHERE `id` = :id AND `user_id` = :user_id AND `revoked_at` IS NULL',
            ['id' => $id, 'user_id' => $userId],
        ) === 1;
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
