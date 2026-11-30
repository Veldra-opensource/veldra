<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Le journal d'audit doit survivre au départ de qui y figure.
 *
 * `moderation_log.staff_id` était en `ON DELETE CASCADE` : supprimer un compte
 * effaçait l'intégralité des décisions qu'il avait prises. Or la suppression de
 * compte est ouverte à tous, y compris au staff — autrement dit, la personne la
 * plus susceptible de vouloir faire disparaître ses traces disposait d'un
 * bouton pour le faire, et le journal se vidait sans que personne ne s'en
 * aperçoive.
 *
 * La clé passe en `SET NULL` : la ligne reste, son auteur devient anonyme.
 * C'est le compromis habituel entre un audit qui tient et un compte qu'on a le
 * droit d'effacer.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Le journal d\'audit survit à la suppression d\'un compte';
    }

    public function up(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `moderation_log` DROP FOREIGN KEY `fk_modlog_staff`');
        $connection->execute('ALTER TABLE `moderation_log` MODIFY `staff_id` INT UNSIGNED NULL');
        $connection->execute(
            'ALTER TABLE `moderation_log`
                ADD CONSTRAINT `fk_modlog_staff` FOREIGN KEY (`staff_id`)
                    REFERENCES `users` (`id`) ON DELETE SET NULL'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute('ALTER TABLE `moderation_log` DROP FOREIGN KEY `fk_modlog_staff`');
        $connection->execute('DELETE FROM `moderation_log` WHERE `staff_id` IS NULL');
        $connection->execute('ALTER TABLE `moderation_log` MODIFY `staff_id` INT UNSIGNED NOT NULL');
        $connection->execute(
            'ALTER TABLE `moderation_log`
                ADD CONSTRAINT `fk_modlog_staff` FOREIGN KEY (`staff_id`)
                    REFERENCES `users` (`id`) ON DELETE CASCADE'
        );
    }
};
