<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Buffer d'inscription porté à 150 Gio, soit un ratio de départ de 15 depuis
 * que le ratio est un solde par tranches de 10 Gio. Seuls les nouveaux
 * comptes en profitent : les comptes existants gardent leur crédit.
 */
return new class implements Migration {
    private const BUFFER = 161_061_273_600;
    private const ANCIEN = 53_687_091_200;

    public function description(): string
    {
        return 'Porte le buffer de ratio initial à 150 Gio (ratio 15 à l\'inscription)';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "UPDATE `settings` SET `value` = :val WHERE `key` = 'user.initial_buffer'",
            ['val' => (string) self::BUFFER],
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            "UPDATE `settings` SET `value` = :val WHERE `key` = 'user.initial_buffer'",
            ['val' => (string) self::ANCIEN],
        );
    }
};
