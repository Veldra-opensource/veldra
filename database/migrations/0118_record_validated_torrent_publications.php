<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

return new class implements Migration {
    public function description(): string
    {
        return 'Historique des publications validées pour le ratio illimité';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'CREATE TABLE IF NOT EXISTS `validated_torrent_publications` (
                `user_id` INT UNSIGNED NOT NULL,
                `info_hash` CHAR(40) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
                PRIMARY KEY (`user_id`, `info_hash`),
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );

        // Les écritures directes, les imports et la modération partagent le même seuil.
        $this->dropTriggers($connection);
        $connection->execute(
            "CREATE TRIGGER `trg_torrents_validated_insert` AFTER INSERT ON `torrents` FOR EACH ROW
             BEGIN
                 IF NEW.`status` = 'active' AND NEW.`uploader_id` IS NOT NULL THEN
                     INSERT INTO `validated_torrent_publications` (`user_id`, `info_hash`)
                     VALUES (NEW.`uploader_id`, NEW.`info_hash`)
                     ON DUPLICATE KEY UPDATE `user_id` = NEW.`uploader_id`;
                 END IF;
             END"
        );
        $connection->execute(
            "CREATE TRIGGER `trg_torrents_validated_update` AFTER UPDATE ON `torrents` FOR EACH ROW
             BEGIN
                 IF NEW.`status` = 'active' AND OLD.`status` <> 'active' AND NEW.`uploader_id` IS NOT NULL THEN
                     INSERT INTO `validated_torrent_publications` (`user_id`, `info_hash`)
                     VALUES (NEW.`uploader_id`, NEW.`info_hash`)
                     ON DUPLICATE KEY UPDATE `user_id` = NEW.`uploader_id`;
                 END IF;
             END"
        );

        $connection->execute(
            "INSERT INTO `validated_torrent_publications` (`user_id`, `info_hash`)
             SELECT `uploader_id`, `info_hash` FROM `torrents`
             WHERE `status` = 'active' AND `uploader_id` IS NOT NULL
             ON DUPLICATE KEY UPDATE `validated_torrent_publications`.`user_id` =
                 `validated_torrent_publications`.`user_id`"
        );
    }

    public function down(Connection $connection): void
    {
        $this->dropTriggers($connection);
        $connection->execute('DROP TABLE IF EXISTS `validated_torrent_publications`');
    }

    private function dropTriggers(Connection $connection): void
    {
        $connection->execute('DROP TRIGGER IF EXISTS `trg_torrents_validated_insert`');
        $connection->execute('DROP TRIGGER IF EXISTS `trg_torrents_validated_update`');
    }
};
