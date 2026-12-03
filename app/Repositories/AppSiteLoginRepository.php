<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Codes d'ouverture du site dans Veldra Upload (empreintes seulement).
 */
final class AppSiteLoginRepository extends Repository
{
    protected string $table = 'app_site_logins';

    public function create(int $userId, #[SensitiveParameter] string $hash, int $ttlSeconds): void
    {
        // Un seul code en attente par membre : le précédent tombe.
        $this->connection->execute(
            'DELETE FROM `app_site_logins` WHERE `user_id` = :user_id AND `used_at` IS NULL',
            ['user_id' => $userId],
        );
        $this->connection->execute(
            'INSERT INTO `app_site_logins` (`user_id`, `code_hash`, `expires_at`)
             VALUES (:user_id, :hash, NOW() + INTERVAL :ttl SECOND)',
            ['user_id' => $userId, 'hash' => $hash, 'ttl' => $ttlSeconds],
        );
    }

    /**
     * Consomme un code et retourne le compte, en une seule écriture
     * conditionnelle : deux présentations du même code ne réussissent pas
     * toutes les deux.
     */
    public function consume(#[SensitiveParameter] string $hash): ?int
    {
        $userId = $this->connection->scalar(
            'SELECT s.`user_id` FROM `app_site_logins` s
             INNER JOIN `users` u ON u.`id` = s.`user_id` AND u.`deleted_at` IS NULL
             WHERE s.`code_hash` = :hash AND s.`used_at` IS NULL AND s.`expires_at` > NOW()
             LIMIT 1',
            ['hash' => $hash],
        );

        if ($userId === null || $userId === false) {
            return null;
        }

        $pris = $this->connection->execute(
            'UPDATE `app_site_logins` SET `used_at` = NOW()
             WHERE `code_hash` = :hash AND `used_at` IS NULL AND `expires_at` > NOW()',
            ['hash' => $hash],
        );

        return $pris === 1 ? (int) $userId : null;
    }

    public function purge(): int
    {
        return $this->connection->execute(
            'DELETE FROM `app_site_logins` WHERE `expires_at` < NOW() - INTERVAL 1 DAY',
        );
    }
}
