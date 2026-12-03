<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;
use AtlasTorrent\Core\Text\Markdown;

/**
 * Recalcule le rendu des descriptions écrites en BBCode.
 *
 * Avant la traduction BBCode → Markdown, une présentation copiée d'un autre
 * tracker s'affichait en balises brutes, sans aucune image. Le rendu est
 * refait depuis le texte saisi, avec le même moteur qu'à la publication ;
 * relancer la migration ne change rien de plus.
 */
return new class implements Migration {
    private const BATCH = 200;

    public function description(): string
    {
        return 'Re-rendu des descriptions écrites en BBCode';
    }

    public function up(Connection $connection): void
    {
        $markdown = new Markdown();
        $lastId = 0;

        do {
            $rows = $connection->select(
                "SELECT `id`, `description` FROM `torrents`
                 WHERE `id` > :last
                   AND (`description` LIKE '%[/b]%' OR `description` LIKE '%[/img]%'
                        OR `description` LIKE '%[/url]%' OR `description` LIKE '%[/color]%'
                        OR `description` LIKE '%[/size]%' OR `description` LIKE '%[/quote]%')
                 ORDER BY `id` LIMIT " . self::BATCH,
                ['last' => $lastId],
            );

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $connection->execute(
                    'UPDATE `torrents` SET `description_rendered` = :rendered WHERE `id` = :id',
                    ['rendered' => $markdown->render((string) $row['description']), 'id' => $lastId],
                );
            }
        } while (count($rows) === self::BATCH);
    }

    public function down(Connection $connection): void
    {
        // Le rendu précédent n'est pas conservé : il se recalcule à la
        // prochaine modification de chaque fiche, rien à défaire.
    }
};
