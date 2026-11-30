<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Freeleech personnel.
 *
 * Le freeleech existait sous deux formes seulement : posé sur un torrent à
 * l'upload, ou décrété globalement par le staff. Aucune des deux ne s'achète,
 * et c'est ce que la boutique demande — un avantage qu'un membre s'accorde
 * lui-même, borné dans le temps, et qui ne concerne que lui.
 *
 * Une date de fin plutôt qu'un drapeau : un drapeau supposerait une tâche qui
 * l'éteigne, et un freeleech qui ne s'éteint pas parce qu'un cron est tombé est
 * exactement le genre de panne qu'on ne remarque pas.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Freeleech personnel : date de fin sur les comptes';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users`
                ADD COLUMN `freeleech_until` DATETIME NULL DEFAULT NULL AFTER `credited_upload`,
                ADD KEY `idx_users_freeleech` (`freeleech_until`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `users`
                DROP KEY `idx_users_freeleech`,
                DROP COLUMN `freeleech_until`'
        );
    }
};
