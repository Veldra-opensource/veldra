<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    /** 50 Gio en octets. */
    private const BUFFER = 53_687_091_200;

    public function description(): string
    {
        return 'Ajoute le buffer de ratio initial (50 Gio) et crédite les comptes existants';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "INSERT IGNORE INTO `settings` (`key`, `value`, `type`, `group`, `description`, `is_public`)
             VALUES ('user.initial_buffer', :val, 'integer', 'ratio',
                     'Buffer de credited_upload accordé à chaque nouveau compte (octets)', 0)",
            ['val' => (string) self::BUFFER],
        );

        // Crédite tous les comptes qui n'ont encore aucun buffer
        // (credited_upload = 0). Les comptes ayant déjà du crédit ne sont pas
        // touchés pour éviter un double-crédit.
        $connection->execute(
            'UPDATE `users` SET `credited_upload` = :buf WHERE `credited_upload` = 0',
            ['buf' => self::BUFFER],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute("DELETE FROM `settings` WHERE `key` = 'user.initial_buffer'");
        // Retire le buffer des comptes qui n'ont que le buffer initial (pas de
        // vrai crédit supplémentaire). Les comptes avec plus de crédit sont
        // laissés en l'état : on ne peut pas savoir ce qui était déjà là.
        $connection->execute(
            'UPDATE `users` SET `credited_upload` = 0 WHERE `credited_upload` = :buf',
            ['buf' => self::BUFFER],
        );
    }
};
