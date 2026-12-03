<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use SensitiveParameter;

/**
 * Codes de connexion par QR code (empreintes seulement).
 */
final class MobileQrLoginRepository extends Repository
{
    protected string $table = 'mobile_qr_logins';

    /**
     * L'échéance est calculée par la base, comme les comparaisons qui la
     * relisent : l'heure de PHP et celle de MySQL peuvent différer.
     */
    public function create(int $userId, #[SensitiveParameter] string $hash, int $ttlSeconds): void
    {
        // Un seul code valable à la fois par membre : le précédent tombe.
        $this->connection->execute(
            'DELETE FROM `mobile_qr_logins` WHERE `user_id` = :user_id AND `used_at` IS NULL',
            ['user_id' => $userId],
        );
        $this->connection->execute(
            'INSERT INTO `mobile_qr_logins` (`user_id`, `code_hash`, `expires_at`)
             VALUES (:user_id, :hash, NOW() + INTERVAL :ttl SECOND)',
            ['user_id' => $userId, 'hash' => $hash, 'ttl' => $ttlSeconds],
        );
    }

    /**
     * Compte lié à un code encore valable, sans le consommer.
     */
    public function pendingUser(#[SensitiveParameter] string $hash): ?int
    {
        $id = $this->connection->scalar(
            'SELECT q.`user_id` FROM `mobile_qr_logins` q
             INNER JOIN `users` u ON u.`id` = q.`user_id` AND u.`deleted_at` IS NULL
             WHERE q.`code_hash` = :hash AND q.`used_at` IS NULL AND q.`expires_at` > NOW()
             LIMIT 1',
            ['hash' => $hash],
        );

        return $id === null || $id === false ? null : (int) $id;
    }

    /**
     * Consomme un code : une seule requête conditionnelle, si bien que deux
     * téléphones qui présenteraient le même code ne peuvent pas tous deux
     * réussir.
     */
    public function consume(#[SensitiveParameter] string $hash): ?int
    {
        $userId = $this->pendingUser($hash);

        if ($userId === null) {
            return null;
        }

        $pris = $this->connection->execute(
            'UPDATE `mobile_qr_logins` SET `used_at` = NOW()
             WHERE `code_hash` = :hash AND `used_at` IS NULL AND `expires_at` > NOW()',
            ['hash' => $hash],
        );

        return $pris === 1 ? $userId : null;
    }

    public function purge(): int
    {
        return $this->connection->execute(
            'DELETE FROM `mobile_qr_logins` WHERE `expires_at` < NOW() - INTERVAL 1 DAY',
        );
    }
}
