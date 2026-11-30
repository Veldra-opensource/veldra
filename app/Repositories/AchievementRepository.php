<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Connection;

/**
 * Compteurs qui servent de critères aux badges.
 *
 * Rassemblés ici plutôt que dispersés dans les dépôts de chaque domaine : ce
 * sont des mesures d'activité, lues seulement pour décerner des badges, et
 * aucun écran n'en a besoin par ailleurs. Les laisser chez le forum, les
 * torrents et les messages aurait dispersé une même intention en quatre
 * endroits.
 *
 * Toutes retournent un entier, jamais null : un critère qui ne se mesure pas
 * vaut zéro, ce qui n'attribue rien.
 */
final class AchievementRepository
{
    private const UNLIMITED_RATIO_UPLOADS = 500;
    private ?bool $publicationHistoryInstalled = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /** Torrents publiés et toujours en ligne. */
    public function publishedTorrents(int $userId): int
    {
        return (int) $this->connection->scalar(
            "SELECT COUNT(*) FROM `torrents` WHERE `uploader_id` = :id AND `status` = 'active'",
            ['id' => $userId],
        );
    }

    public function hasUnlimitedRatio(int $userId): bool
    {
        // Le déploiement des fichiers peut précéder la migration SQL.
        $this->publicationHistoryInstalled ??= (bool) $this->connection->scalar(
            "SELECT EXISTS (
                SELECT 1 FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'validated_torrent_publications'
            )"
        );
        if (!$this->publicationHistoryInstalled) {
            return false;
        }

        $validated = (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `validated_torrent_publications` WHERE `user_id` = :id',
            ['id' => $userId],
        );

        return $validated >= self::UNLIMITED_RATIO_UPLOADS;
    }

    /**
     * Volume publié, en giga-octets.
     *
     * Le poids du catalogue apporté compte autant que le nombre de dépôts :
     * publier un film de 20 Go n'est pas publier vingt fichiers d'un Go.
     */
    public function publishedGigabytes(int $userId): int
    {
        $octets = (int) $this->connection->scalar(
            "SELECT COALESCE(SUM(`size_bytes`), 0) FROM `torrents`
             WHERE `uploader_id` = :id AND `status` = 'active'",
            ['id' => $userId],
        );

        return intdiv($octets, 1024 ** 3);
    }

    /** Téléchargements complets sur les torrents publiés par le membre. */
    public function downloadsOnOwnTorrents(int $userId): int
    {
        return (int) $this->connection->scalar(
            "SELECT COALESCE(SUM(`times_completed`), 0) FROM `torrents`
             WHERE `uploader_id` = :id AND `status` = 'active'",
            ['id' => $userId],
        );
    }

    /** Sujets ouverts sur le forum. */
    public function forumTopics(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_topics` WHERE `author_id` = :id',
            ['id' => $userId],
        );
    }

    /** Messages du membre retenus comme solution par l'auteur d'un sujet. */
    public function forumSolutions(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_topics` t
             JOIN `forum_posts` p ON p.`id` = t.`solution_post_id`
             WHERE p.`author_id` = :id',
            ['id' => $userId],
        );
    }

    /** Commentaires déposés sous des torrents. */
    public function torrentComments(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_comments` WHERE `user_id` = :id',
            ['id' => $userId],
        );
    }

    /** Invitations envoyées et effectivement utilisées. */
    public function invitesUsed(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `invitations`
             WHERE `created_by` = :id AND `used_at` IS NOT NULL',
            ['id' => $userId],
        );
    }

    /**
     * Points bonus gagnés depuis toujours.
     *
     * Les gains, pas le solde : dépenser en boutique ne doit pas reprendre un
     * badge déjà obtenu, ni empêcher d'en obtenir un.
     */
    public function bonusEarned(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COALESCE(SUM(`delta`), 0) FROM `bonus_events`
             WHERE `user_id` = :id AND `delta` > 0',
            ['id' => $userId],
        );
    }

    /** Obligations de seed honorées. */
    public function hitAndRunsCleared(int $userId): int
    {
        return (int) $this->connection->scalar(
            "SELECT COUNT(*) FROM `hit_and_runs`
             WHERE `user_id` = :id AND `status` = 'cleared'",
            ['id' => $userId],
        );
    }

    /** Torrents mis en favori. */
    public function favorites(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `torrent_favorites` WHERE `user_id` = :id',
            ['id' => $userId],
        );
    }

    /** Réactions reçues sur les messages du forum. */
    public function reactionsReceived(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*) FROM `forum_post_reactions` r
             JOIN `forum_posts` p ON p.`id` = r.`post_id`
             WHERE p.`author_id` = :id AND r.`user_id` <> :auteur',
            ['id' => $userId, 'auteur' => $userId],
        );
    }
}
