<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Env;

/**
 * Crée le compte de prévisualisation (preview user).
 *
 * Ce compte ne vit pas dans la migration 0109 : users.primary_role_id porte
 * une clé étrangère vers roles, et roles n'est rempli que par le seeder 0001.
 * Toute insertion faite au rang des migrations échouerait donc sur une base
 * neuve — les migrations précèdent systématiquement les seeders.
 *
 * Idempotent : si le compte existe déjà, seul le drapeau est posé.
 *
 * Jamais créé en production : son mot de passe est public dans le dépôt.
 */
return static function (Connection $db): int {
    // Données et comptes de démonstration : jamais en production.
    if (Env::get('APP_ENV', 'production') === 'production') {
        return 0;
    }

    $exists = $db->scalar(
        'SELECT `id` FROM `users` WHERE `username_canonical` = ?',
        ['test']
    );

    if ($exists === null) {
        $passwordHash = password_hash('12345678', PASSWORD_ARGON2ID);
        $secretCodeHash = password_hash('12345678', PASSWORD_ARGON2ID);
        $passkey = bin2hex(random_bytes(32));

        $buffer = (int) ($db->scalar(
            "SELECT `value` FROM `settings` WHERE `key` = 'user.initial_buffer'"
        ) ?? 0);

        $db->execute(
            'INSERT INTO `users`
                (`username`, `username_canonical`, `password_hash`, `secret_code_hash`,
                 `passkey`, `primary_role_id`, `is_preview`, `credited_upload`, `created_at`)
             VALUES (?, ?, ?, ?, ?, 1, 1, ?, NOW())',
            ['Test', 'test', $passwordHash, $secretCodeHash, $passkey, $buffer]
        );

        return 1;
    }

    $db->execute(
        'UPDATE `users` SET `is_preview` = 1 WHERE `username_canonical` = ?',
        ['test']
    );

    return 0;
};
