<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Commentaires des torrents.
 */
final class TorrentCommentRepository extends Repository
{
    protected string $table = 'torrent_comments';

    /**
     * Commentaires racines paginés d'un torrent, avec l'auteur.
     *
     * La pagination porte sur les commentaires racines : les réponses suivent
     * leur parent, jamais séparées par une coupure de page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginateForTorrent(int $torrentId, int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT cm.`id`, cm.`content_rendered`, cm.`created_at`, cm.`vote_count`,
                    (SELECT COUNT(*) FROM `torrent_comments` rc WHERE rc.`parent_id` = cm.`id`) AS `reply_count`,
                    u.`username`, u.`id` AS `user_id`
             FROM `torrent_comments` cm
             JOIN `users` u ON u.`id` = cm.`user_id`
             WHERE cm.`torrent_id` = :torrent_id AND cm.`parent_id` IS NULL
             ORDER BY cm.`created_at`, cm.`id`
             LIMIT ' . $limit . ' OFFSET ' . max(0, $offset),
            ['torrent_id' => $torrentId],
        );
    }

    /**
     * Réponses d'un commentaire racine, avec l'auteur.
     *
     * @return array<int, array<string, mixed>>
     */
    public function repliesForTorrent(int $torrentId, int $parentId): array
    {
        return $this->connection->select(
            'SELECT cm.`id`, cm.`content_rendered`, cm.`created_at`, cm.`vote_count`, cm.`parent_id`,
                    u.`username`, u.`id` AS `user_id`
             FROM `torrent_comments` cm
             JOIN `users` u ON u.`id` = cm.`user_id`
             WHERE cm.`torrent_id` = :torrent_id AND cm.`parent_id` = :parent_id
             ORDER BY cm.`created_at`, cm.`id`',
            ['torrent_id' => $torrentId, 'parent_id' => $parentId],
        );
    }

    /**
     * Commentaire d'un torrent donné.
     *
     * @return array<string, mixed>|null
     */
    public function findForTorrent(int $commentId, int $torrentId): ?array
    {
        return $this->connection->selectOne(
            'SELECT `id`, `torrent_id`, `user_id`, `parent_id`, `vote_count`
             FROM `torrent_comments`
             WHERE `id` = :id AND `torrent_id` = :torrent_id',
            ['id' => $commentId, 'torrent_id' => $torrentId],
        );
    }

    public function countForTorrent(int $torrentId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_comments` WHERE `torrent_id` = :torrent_id',
            ['torrent_id' => $torrentId],
        );
    }

    public function countRootsForTorrent(int $torrentId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_comments`
             WHERE `torrent_id` = :torrent_id AND `parent_id` IS NULL',
            ['torrent_id' => $torrentId],
        );
    }

    /**
     * @return int Identifiant du commentaire inséré.
     */
    public function add(int $torrentId, int $userId, string $content, string $contentRendered): int
    {
        return $this->insert([
            'torrent_id' => $torrentId,
            'user_id' => $userId,
            'content' => $content,
            'content_rendered' => $contentRendered,
        ]);
    }

    /**
     * @return int Identifiant de la réponse insérée.
     */
    public function addReply(int $torrentId, int $parentId, int $userId, string $content, string $contentRendered): int
    {
        return $this->insert([
            'torrent_id' => $torrentId,
            'parent_id' => $parentId,
            'user_id' => $userId,
            'content' => $content,
            'content_rendered' => $contentRendered,
        ]);
    }

    /**
     * Derniers commentaires du site, tous torrents confondus.
     *
     * Sert la file de modération : jusqu'ici les commentaires ne se relisaient
     * qu'un torrent à la fois, ce qui rendait impossible de repérer une série
     * de messages déposés à la chaîne — précisément ce qu'on cherche.
     *
     * @param string $search Filtre sur le contenu ou le pseudo ; vide pour tout.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginateForStaff(string $search, int $limit, int $offset): array
    {
        [$where, $params] = $this->staffFilter($search);

        return $this->connection->select(
            'SELECT cm.`id`, cm.`content`, cm.`created_at`, cm.`parent_id`,
                    u.`id` AS `user_id`, u.`username`,
                    t.`id` AS `torrent_id`, t.`title` AS `torrent_title`
             FROM `torrent_comments` cm
             JOIN `users` u ON u.`id` = cm.`user_id`
             JOIN `torrents` t ON t.`id` = cm.`torrent_id`
             ' . $where . '
             ORDER BY cm.`created_at` DESC, cm.`id` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params,
        );
    }

    public function countForStaff(string $search): int
    {
        [$where, $params] = $this->staffFilter($search);

        return (int) $this->connection->scalar(
            'SELECT COUNT(*)
             FROM `torrent_comments` cm
             JOIN `users` u ON u.`id` = cm.`user_id`
             JOIN `torrents` t ON t.`id` = cm.`torrent_id` ' . $where,
            $params,
        );
    }

    /**
     * Supprime un commentaire et ses réponses.
     *
     * Les réponses partent avec lui : laissées seules, elles répondraient à un
     * message absent et deviendraient incompréhensibles.
     *
     * `parent_id` porte une clé étrangère en cascade sur la table elle-même.
     * Emporter le parent et ses réponses dans un seul `DELETE ... OR` fait
     * échouer InnoDB (erreur 1032) : il supprime une ligne, puis la cascade la
     * cherche encore. Les réponses partent donc en premier, explicitement.
     *
     * @return int Nombre de lignes réellement supprimées.
     */
    public function deleteWithReplies(int $commentId): int
    {
        $reponses = $this->connection->execute(
            'DELETE FROM `torrent_comments` WHERE `parent_id` = :parent',
            ['parent' => $commentId],
        );

        $parent = $this->connection->execute(
            'DELETE FROM `torrent_comments` WHERE `id` = :id',
            ['id' => $commentId],
        );

        // Seul le parent compte comme « supprimé » : c'est lui que le staff a
        // coché, les réponses ne font que suivre.
        return $parent > 0 ? $parent : ($reponses > 0 ? 1 : 0);
    }

    /**
     * Filtre commun à la liste et au décompte, pour qu'ils ne divergent pas.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function staffFilter(string $search): array
    {
        $search = trim($search);

        if ($search === '') {
            return ['', []];
        }

        // Deux marques nommées différemment : la préparation est native, et
        // PDO ne réécrit pas un nom employé deux fois.
        return [
            'WHERE (cm.`content` LIKE :contenu OR u.`username` LIKE :pseudo)',
            ['contenu' => '%' . $search . '%', 'pseudo' => '%' . $search . '%'],
        ];
    }
}
