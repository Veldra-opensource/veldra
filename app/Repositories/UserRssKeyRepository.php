<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Clés de flux RSS personnelles des membres (colonne `users.rss_key`).
 */
final class UserRssKeyRepository extends Repository
{
    protected string $table = 'users';

    /**
     * Compte porteur d'une clé de flux RSS.
     */
    public function idForRssKey(string $key): ?int
    {
        $valeur = $this->connection->scalar(
            'SELECT `id` FROM `users` WHERE `rss_key` = :k',
            ['k' => $key],
        );

        return $valeur === null ? null : (int) $valeur;
    }

    /**
     * Clé de flux RSS d'un membre, générée si elle manque.
     *
     * Générée à la lecture plutôt qu'à l'inscription : un compte créé avant
     * l'existence du flux doit en obtenir une sans intervention.
     */
    public function rssKey(int $userId): string
    {
        $valeur = $this->connection->scalar(
            'SELECT `rss_key` FROM `users` WHERE `id` = :id',
            ['id' => $userId],
        );

        if (is_string($valeur) && $valeur !== '') {
            return $valeur;
        }

        return $this->regenerateRssKey($userId);
    }

    /**
     * Remplace la clé de flux : l'ancienne cesse aussitôt de fonctionner.
     */
    public function regenerateRssKey(int $userId): string
    {
        $key = bin2hex(random_bytes(16));

        $this->connection->execute(
            'UPDATE `users` SET `rss_key` = :k WHERE `id` = :id',
            ['k' => $key, 'id' => $userId],
        );

        return $key;
    }
}
