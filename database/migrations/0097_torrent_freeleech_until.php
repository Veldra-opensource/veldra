<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Échéance du freeleech posé sur un torrent à la publication.
 *
 * Le drapeau `is_freeleech` n'avait pas de fin : coché au dépôt, il valait
 * jusqu'à ce que quelqu'un pense à le retirer à la main. Personne n'y pense,
 * et le catalogue se retrouve peuplé de torrents dont le téléchargement ne
 * compte plus jamais — le ratio, seul levier de partage du site, s'en trouve
 * vidé de son sens.
 *
 * La colonne ne concerne que le freeleech attaché au torrent. Le freeleech
 * global, l'hebdomadaire et le personnel ont chacun leur propre échéance
 * ailleurs : ils ne sont pas touchés par ce plafond.
 *
 * `NULL` signifie « sans échéance » : c'est l'état des torrents déjà en
 * freeleech avant cette migration, et celui d'un freeleech posé par le staff
 * depuis l'administration, qui reste une décision explicite.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Échéance du freeleech attaché à un torrent';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
                ADD COLUMN `freeleech_until` DATETIME NULL DEFAULT NULL AFTER `freeleech_auto`,
                ADD INDEX `idx_torrents_freeleech_until` (`freeleech_until`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
                DROP INDEX `idx_torrents_freeleech_until`,
                DROP COLUMN `freeleech_until`'
        );
    }
};
