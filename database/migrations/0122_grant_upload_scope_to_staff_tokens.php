<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Rend la portée « upload » aux jetons existants du staff.
 *
 * La migration 0121 a créé la portée en la retirant à tous les jetons. Les
 * jetons du staff, propriétaire compris, se sont retrouvés incapables de
 * publier par l'API. Cette migration ne vise que les jetons actifs du staff
 * qui existaient déjà. La règle reste la même pour tous ensuite : un nouveau
 * jeton ne publie que si la case est cochée, ou si le bouton « Autoriser la
 * publication » a été utilisé.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Portée upload rendue aux jetons existants du staff';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            "UPDATE `api_tokens` t
             JOIN `users` u ON u.`id` = t.`user_id`
             JOIN `roles` r ON r.`id` = u.`primary_role_id`
             SET t.`scopes` = 'upload'
             WHERE r.`is_staff` = 1 AND t.`revoked_at` IS NULL AND t.`scopes` = ''"
        );
    }

    public function down(Connection $connection): void
    {
        // Rien à défaire de façon sûre : on ne sait plus quels jetons avaient
        // la portée avant cette migration.
    }
};
