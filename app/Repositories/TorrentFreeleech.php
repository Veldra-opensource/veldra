<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

/**
 * Freeleech : échéances et marquage automatique.
 *
 * Consommé par `TorrentRepository`, qui fournit les clauses partagées
 * (`searchClause()`, `listSelect()`, `listQuery()`…) et la connexion.
 */
trait TorrentFreeleech
{
    /**
     * Torrents dont le freeleech de publication est arrivé à échéance.
     *
     * `freeleech_auto` est écarté : celui-là appartient à la tâche de
     * sauvetage, qui le lève selon l'état de l'essaim et non selon l'horloge.
     *
     * @return list<array{id: int, title: string, info_hash: string, is_public: bool}>
     */
    public function freeleechExpired(int $limit = 200): array
    {
        $rows = $this->connection->select(
            "SELECT `id`, `title`, `info_hash`, `is_public`
             FROM `torrents`
             WHERE `is_freeleech` = 1
               AND `freeleech_auto` = 0
               AND `freeleech_until` IS NOT NULL
               AND `freeleech_until` <= NOW()
             ORDER BY `freeleech_until`
             LIMIT " . max(1, $limit),
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'info_hash' => (string) $row['info_hash'],
            'is_public' => (bool) $row['is_public'],
        ], $rows);
    }
    /**
     * Lève le freeleech arrivé à échéance et efface la date.
     *
     * La date part avec le drapeau : la garder ferait reparaître le torrent
     * dans la liste des échéances à chaque passage.
     */
    public function expireFreeleech(int $id): void
    {
        $this->connection->execute(
            'UPDATE `torrents`
             SET `is_freeleech` = 0, `freeleech_until` = NULL
             WHERE `id` = :id',
            ['id' => $id],
        );
    }
    /**
     * Marque un freeleech posé par la tâche de sauvetage.
     *
     * Distingué du freeleech posé à la main : seul l'automatique se lève tout
     * seul, sinon la tâche défferait le travail du staff à la première
     * remontée d'essaim.
     */
    public function setAutoFreeleech(int $id, bool $actif): void
    {
        $this->connection->execute(
            // Deux placeholders distincts : la préparation est native, et PDO
            // ne réécrit pas un nom employé deux fois.
            'UPDATE `torrents`
             SET `is_freeleech` = :actif, `freeleech_auto` = :auto
             WHERE `id` = :id',
            ['actif' => $actif ? 1 : 0, 'auto' => $actif ? 1 : 0, 'id' => $id],
        );
    }
}
