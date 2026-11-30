<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;
use AtlasTorrent\Core\Exceptions\ForbiddenException;

/**
 * Écritures de la suppression d'un compte.
 *
 * Séparées du dépôt généraliste : ce sont des suppressions massives et
 * irréversibles, qui n'ont rien à faire à côté des lectures alimentant les
 * vues. Les avoir en un seul endroit permet de relire d'un coup d'œil tout ce
 * qu'une suppression emporte.
 *
 * La ligne `users` est réellement détruite : le reste part par cascade. Seuls
 * les torrents sont préservés, et pour cela réattribués au compte anonyme.
 */
final class UserDeletionRepository extends Repository
{
    protected string $table = 'users';

    /** Pseudo du compte anonyme qui recueille les torrents des comptes supprimés. */
    public const GHOST_USERNAME = 'compte-supprime';

    /**
     * Identifiant du compte anonyme, créé au premier besoin.
     *
     * Un compte unique et partagé, plutôt qu'un par départ : deux torrents
     * publiés par deux ex-membres différents ne doivent pas être rattachables
     * l'un à l'autre. Il est marqué supprimé dès sa création, ce qui le rend
     * invisible aux listes et aux recherches, et sa connexion impossible.
     */
    public function ensureGhost(string $unusableHash, string $unusablePasskey): int
    {
        $existing = $this->connection->selectOne(
            'SELECT `id`, `deleted_at` FROM `users` WHERE `username_canonical` = :name FOR UPDATE',
            ['name' => self::GHOST_USERNAME],
        );

        if ($existing !== null) {
            // Un membre ayant choisi ce pseudo avant sa réservation ne devient
            // jamais propriétaire des publications des comptes supprimés.
            if ($existing['deleted_at'] === null) {
                throw new ForbiddenException('La suppression est temporairement indisponible. Contactez le staff.');
            }

            return (int) $existing['id'];
        }

        $this->connection->execute(
            'INSERT INTO `users`
                (`username`, `username_canonical`, `password_hash`, `secret_code_hash`,
                 `passkey`, `primary_role_id`, `deleted_at`)
             VALUES (:name, :canonical, :hash, :hash2, :passkey,
                 (SELECT `id` FROM `roles` ORDER BY `level` ASC, `id` ASC LIMIT 1), NOW())',
            [
                'name' => self::GHOST_USERNAME,
                'canonical' => self::GHOST_USERNAME,
                'hash' => $unusableHash,
                'hash2' => $unusableHash,
                'passkey' => $unusablePasskey,
            ],
        );

        return $this->connection->lastInsertId();
    }

    /**
     * Noms de fichiers déposés par le membre, par répertoire.
     *
     * Relevés avant la suppression : une fois les lignes parties, plus rien ne
     * dit quels fichiers sont devenus orphelins.
     *
     * @return array{forum: array<int, string>, messages: array<int, string>}
     */
    public function collectAttachmentFiles(int $userId): array
    {
        return [
            'forum' => array_column($this->connection->select(
                'SELECT `filename` FROM `forum_attachments` WHERE `user_id` = :id',
                ['id' => $userId],
            ), 'filename'),
            'messages' => array_column($this->connection->select(
                'SELECT `filename` FROM `message_attachments` WHERE `sender_id` = :id',
                ['id' => $userId],
            ), 'filename'),
        ];
    }

    /**
     * Membres dont la réputation dépend d'une action de ce compte.
     *
     * Leurs points sont recalculés après coup : les événements dont il est
     * l'auteur partent avec lui, et le cache `users.reputation` mentirait.
     *
     * @return array<int, int>
     */
    public function reputationBeneficiaries(int $userId): array
    {
        return array_map(
            static fn (mixed $id): int => (int) $id,
            array_column($this->connection->select(
                'SELECT DISTINCT `user_id` FROM `reputation_events`
                 WHERE `actor_id` = :actor AND `user_id` <> :self',
                ['actor' => $userId, 'self' => $userId],
            ), 'user_id'),
        );
    }

    /**
     * Forums touchés par les sujets et messages du membre.
     *
     * @return array<int, int>
     */
    public function affectedForums(int $userId): array
    {
        return array_map(
            static fn (mixed $id): int => (int) $id,
            array_column($this->connection->select(
                'SELECT DISTINCT t.`forum_id`
                 FROM `forum_topics` t
                 LEFT JOIN `forum_posts` p ON p.`topic_id` = t.`id`
                 WHERE t.`author_id` = :a OR p.`author_id` = :b',
                ['a' => $userId, 'b' => $userId],
            ), 'forum_id'),
        );
    }

    /**
     * Supprime les contributions au forum.
     *
     * Les sujets ouverts par le membre partent entiers : un sujet privé de la
     * question qui l'a lancé ne veut plus rien dire, et les réponses seules
     * n'ont plus de contexte. Ses réponses ailleurs sont retirées une à une.
     */
    public function deleteForumContributions(int $userId): void
    {
        // Une réponse désignée comme solution est pointée par son sujet : le
        // lien doit tomber avant la ligne, sinon la contrainte s'y oppose.
        $this->connection->execute(
            'UPDATE `forum_topics` t
             JOIN `forum_posts` p ON p.`id` = t.`solution_post_id`
             SET t.`solution_post_id` = NULL
             WHERE p.`author_id` = :id',
            ['id' => $userId],
        );

        $this->connection->execute(
            'DELETE FROM `forum_posts` WHERE `topic_id` IN (
                 SELECT `id` FROM (
                     SELECT `id` FROM `forum_topics` WHERE `author_id` = :id
                 ) AS `sujets`
             )',
            ['id' => $userId],
        );

        $this->connection->execute('DELETE FROM `forum_topics` WHERE `author_id` = :id', ['id' => $userId]);
        $this->connection->execute('DELETE FROM `forum_posts` WHERE `author_id` = :id', ['id' => $userId]);

        // Un sujet dont il ne reste aucun message n'est plus qu'un titre vide.
        $this->connection->execute(
            'DELETE FROM `forum_topics`
             WHERE NOT EXISTS (
                 SELECT 1 FROM `forum_posts` p WHERE p.`topic_id` = `forum_topics`.`id`
             )'
        );
    }

    /**
     * Supprime les messages privés envoyés, puis les fils devenus vides.
     */
    public function deleteMessages(int $userId): void
    {
        $this->connection->execute('DELETE FROM `messages` WHERE `sender_id` = :id', ['id' => $userId]);
        $this->connection->execute(
            'DELETE FROM `conversation_members` WHERE `user_id` = :id',
            ['id' => $userId],
        );

        // Un fil sans message, ou que plus personne ne peut lire, est purgé.
        $this->connection->execute(
            'DELETE FROM `conversations`
             WHERE NOT EXISTS (
                     SELECT 1 FROM `conversation_members` cm
                     WHERE cm.`conversation_id` = `conversations`.`id`
                 )
                OR NOT EXISTS (
                     SELECT 1 FROM `messages` m
                     WHERE m.`conversation_id` = `conversations`.`id`
                 )'
        );
    }

    /**
     * Règle le sort des teams fondées par le membre.
     *
     * Une team dont il était le seul membre disparaît avec lui. Une team qui
     * vit encore est conservée et rattachée au compte anonyme : la dissoudre
     * priverait ses autres membres d'un espace qui n'appartenait pas au
     * fondateur seul.
     */
    public function handleTeams(int $userId, int $ghostId): void
    {
        $this->connection->execute(
            'DELETE FROM `teams`
             WHERE `created_by` = :owner
               AND NOT EXISTS (
                   SELECT 1 FROM `team_members` tm
                   WHERE tm.`team_id` = `teams`.`id` AND tm.`user_id` <> :self
               )',
            ['owner' => $userId, 'self' => $userId],
        );

        $this->connection->execute(
            'UPDATE `teams` SET `created_by` = :ghost WHERE `created_by` = :owner',
            ['ghost' => $ghostId, 'owner' => $userId],
        );

        $this->connection->execute('DELETE FROM `team_members` WHERE `user_id` = :id', ['id' => $userId]);

        // Une team sans responsable ne se gère plus : le plus ancien membre
        // restant prend le relais.
        $this->connection->execute(
            'UPDATE `team_members` tm
             JOIN (
                 SELECT `team_id`, MIN(`joined_at`) AS `first_joined`
                 FROM `team_members`
                 GROUP BY `team_id`
             ) AS `premier` ON `premier`.`team_id` = tm.`team_id`
                           AND `premier`.`first_joined` = tm.`joined_at`
             SET tm.`role` = \'leader\'
             WHERE NOT EXISTS (
                 SELECT 1 FROM (SELECT * FROM `team_members`) AS `autres`
                 WHERE `autres`.`team_id` = tm.`team_id` AND `autres`.`role` = \'leader\'
             )'
        );
    }

    /**
     * Réattribue les torrents au compte anonyme.
     *
     * Seule exception à la suppression intégrale : un torrent retiré casserait
     * le partage en cours pour tous ceux qui le téléchargent.
     */
    public function reassignTorrents(int $userId, int $ghostId): void
    {
        $this->connection->execute(
            'UPDATE `torrents` SET `uploader_id` = :ghost WHERE `uploader_id` = :owner',
            ['ghost' => $ghostId, 'owner' => $userId],
        );
    }

    /**
     * Clôt les signalements visant ce compte.
     *
     * `reports.subject_id` est polymorphe : aucune clé étrangère ne le relie au
     * compte, donc rien ne part en cascade. Sans ce passage, la file de
     * modération garderait indéfiniment des signalements visant quelqu'un qui
     * n'existe plus.
     */
    public function closeReportsAgainst(int $userId, string $resolution): void
    {
        $this->connection->execute(
            'UPDATE `reports`
             SET `status` = "handled", `handled_at` = NOW(), `resolution` = :resolution
             WHERE `subject_type` = "user" AND `subject_id` = :id AND `status` = "open"',
            ['resolution' => $resolution, 'id' => $userId],
        );
    }

    /**
     * Détruit la ligne du compte. Tout ce qui y restait rattaché part en cascade.
     */
    public function deleteUser(int $userId): void
    {
        $this->connection->execute('DELETE FROM `users` WHERE `id` = :id', ['id' => $userId]);
    }
}
