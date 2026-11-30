<?php

declare(strict_types=1);

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migration;

/**
 * Index FULLTEXT pour la recherche du catalogue.
 *
 * Le catalogue vise 50 000 à 100 000 torrents : la recherche en `LIKE %…%`
 * sur le titre ET la description force un balayage complet de la table à
 * chaque requête — plus tenable à ce volume. L'index inversé de InnoDB
 * ramène la recherche à une lecture d'index, et ajoute la pertinence
 * (tri par score) et la recherche multi-mots que le LIKE ne sait pas faire.
 *
 * Choix imposés par l'environnement :
 * - MariaDB 10.11 n'a pas le parser `ngram` de MySQL (ni Mroonga installé) :
 *   on utilise le FULLTEXT InnoDB standard, mots entiers ;
 * - `innodb_ft_min_token_size = 3` : les mots de 1-2 caractères (« 4K »,
 *   « UHD », « HD ») ne sont pas indexés. Le repository compense : une
 *   recherche dont aucun mot n'atteint cette taille retombe sur le LIKE.
 *
 * Les colonnes indexées sont la source (`title`, `description`) : indexer
 * `description_rendered` doublerait la place pour du HTML sans gain de
 * pertinence. Les stopwords par défaut de MariaDB restent actifs : les mots
 * courants (« le », « la », « de ») sont ignorés, ce qui est un bien ici.
 */
return new class implements Migration {
    public function description(): string
    {
        return 'Recherche FULLTEXT du catalogue';
    }

    public function up(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents`
                ADD FULLTEXT KEY `ft_torrents_search` (`title`, `description`)'
        );
    }

    public function down(Connection $connection): void
    {
        $connection->execute(
            'ALTER TABLE `torrents` DROP INDEX `ft_torrents_search`'
        );
    }
};
