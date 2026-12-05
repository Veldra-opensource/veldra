<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

final class RememberLoginRepository extends Repository
{
    protected string $table = 'remember_logins';

    public function issue(string $hash, int $userId, string $stamp, int $expires): void
    {
        $this->connection->execute('INSERT INTO remember_logins (token_hash,user_id,credential_stamp,expires_at)
            VALUES (:h,:u,:s,:e)', ['h'=>$hash,'u'=>$userId,'s'=>$stamp,'e'=>$expires]);
    }

    public function findValid(string $hash, int $now): ?array
    {
        return $this->connection->selectOne('SELECT user_id,credential_stamp,expires_at FROM remember_logins
            WHERE token_hash=:h AND expires_at>:n', ['h'=>$hash,'n'=>$now]);
    }

    public function rotate(string $old, string $new, int $now): bool
    {
        return $this->connection->execute('UPDATE remember_logins SET token_hash=:new
            WHERE token_hash=:old AND expires_at>:n', ['new'=>$new,'old'=>$old,'n'=>$now]) === 1;
    }

    public function revoke(string $hash): void
    {
        $this->connection->execute('DELETE FROM remember_logins WHERE token_hash=:h', ['h'=>$hash]);
    }

    public function purge(int $now): void
    {
        $this->connection->execute('DELETE FROM remember_logins WHERE expires_at<=:n', ['n'=>$now]);
    }
}
