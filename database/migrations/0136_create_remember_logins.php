<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    public function description(): string { return 'Jetons de reconnexion web révocables'; }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS remember_logins (
                token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                credential_stamp CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                expires_at BIGINT UNSIGNED NOT NULL,
                INDEX idx_remember_expiry (expires_at),
                INDEX idx_remember_user (user_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('DROP TABLE IF EXISTS remember_logins');
    }
};
