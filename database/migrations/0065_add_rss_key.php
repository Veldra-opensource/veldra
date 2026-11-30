<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Clé de flux RSS, distincte de la clé d'annonce.
 *
 * Une seule clé pour tout aurait été plus simple, et bien pire : un flux RSS
 * se colle dans un agrégateur, se partage par mégarde, se retrouve dans
 * l'historique d'un navigateur. La clé d'annonce, elle, identifie le compte
 * auprès du tracker et vaut ratio — les deux ne peuvent pas être le même
 * secret.
 *
 * La séparation permet aussi de révoquer l'une sans l'autre : couper un flux
 * qui a fuité ne doit pas obliger à reconfigurer tous ses torrents en cours.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Clé personnelle de flux RSS';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users`
                ADD COLUMN `rss_key` CHAR(32) NULL DEFAULT NULL AFTER `passkey`,
                ADD UNIQUE KEY `uq_users_rss_key` (`rss_key`)'
        );

        // Les comptes existants en reçoivent une immédiatement : une colonne
        // nulle obligerait chaque lecture du flux à gérer le cas « pas encore
        // de clé », et le membre découvrirait une page vide sans comprendre.
        $connection->execute(
            'UPDATE `users` SET `rss_key` = LOWER(HEX(RANDOM_BYTES(16))) WHERE `rss_key` IS NULL'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users` DROP KEY `uq_users_rss_key`, DROP COLUMN `rss_key`'
        );
    }
};
