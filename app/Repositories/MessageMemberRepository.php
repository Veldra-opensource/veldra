<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Appartenance et état de lecture des conversations.
 *
 * Chaque membre garde sa propre ligne : dernier message lu (par identifiant,
 * sans ambiguïté de date) et archivage. Un message non lu ramène la
 * conversation dans la boîte de réception des deux membres.
 */
final class MessageMemberRepository extends Repository
{
    protected string $table = 'conversation_members';

    public function add(int $conversationId, int $userId, string $role = 'member'): void
    {
        $this->insert([
            'conversation_id' => $conversationId,
            'user_id' => $userId,
            'role' => $role,
        ]);
    }

    /**
     * Membres de la conversation, propriétaire en tête.
     *
     * @return array<int, array<string, mixed>>
     */
    public function membersOf(int $conversationId): array
    {
        return $this->connection->select(
            'SELECT cm.`user_id`, cm.`role`, cm.`created_at`, cm.`last_read_at`,
                    u.`username`, u.`avatar_path`
             FROM `conversation_members` cm
             JOIN `users` u ON u.`id` = cm.`user_id`
             WHERE cm.`conversation_id` = :c
             ORDER BY cm.`role` = "owner" DESC, u.`username` ASC',
            ['c' => $conversationId],
        );
    }

    public function setRole(int $conversationId, int $userId, string $role): void
    {
        $this->connection->execute(
            'UPDATE `conversation_members` SET `role` = :role
             WHERE `conversation_id` = :c AND `user_id` = :user',
            ['role' => $role, 'c' => $conversationId, 'user' => $userId],
        );
    }

    /**
     * Membre le plus ancien hors celui qui part, pour reprendre la propriété.
     *
     * Sans successeur, un groupe se retrouverait sans personne pour le gérer.
     */
    public function oldestMemberExcept(int $conversationId, int $userId): ?int
    {
        $id = $this->connection->scalar(
            'SELECT `user_id` FROM `conversation_members`
             WHERE `conversation_id` = :c AND `user_id` <> :user
             ORDER BY `id` ASC LIMIT 1',
            ['c' => $conversationId, 'user' => $userId],
        );

        return $id === null ? null : (int) $id;
    }

    /**
     * Identifiants des membres, pour les notifications.
     *
     * @return array<int, int>
     */
    public function userIds(int $conversationId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['user_id'],
            $this->connection->select(
                'SELECT `user_id` FROM `conversation_members` WHERE `conversation_id` = :c',
                ['c' => $conversationId],
            ),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findFor(int $conversationId, int $userId): ?array
    {
        return $this->findBy(['conversation_id' => $conversationId, 'user_id' => $userId]);
    }

    public function countFor(int $conversationId): int
    {
        return $this->count(['conversation_id' => $conversationId]);
    }

    /**
     * Marque la conversation comme lue jusqu'au message donné.
     *
     * `last_read_at` est posé en même temps : il alimente l'accusé « Vu à
     * HH:MM » affiché à l'expéditeur.
     */
    public function markRead(int $conversationId, int $userId, int $lastReadMessageId): void
    {
        $this->connection->execute(
            'UPDATE `conversation_members`
             SET `last_read_message_id` = :last, `last_read_at` = NOW()
             WHERE `conversation_id` = :c AND `user_id` = :user',
            ['last' => $lastReadMessageId, 'c' => $conversationId, 'user' => $userId],
        );
    }

    public function setPinned(int $conversationId, int $userId, bool $pinned): void
    {
        $this->connection->execute(
            'UPDATE `conversation_members`
             SET `pinned_at` = ' . ($pinned ? 'NOW()' : 'NULL') . '
             WHERE `conversation_id` = :c AND `user_id` = :user',
            ['c' => $conversationId, 'user' => $userId],
        );
    }

    /**
     * Remet la conversation en non lue pour un membre.
     *
     * Le pointeur recule au message précédent le dernier : marquer non lu doit
     * faire réapparaître au moins un message neuf, sinon l'action n'aurait
     * aucun effet visible.
     */
    public function markUnread(int $conversationId, int $userId): void
    {
        $this->connection->execute(
            'UPDATE `conversation_members` cm
             SET cm.`last_read_message_id` = COALESCE((
                     SELECT MAX(m.`id`) FROM `messages` m
                     WHERE m.`conversation_id` = :c1
                       AND m.`id` < (SELECT MAX(m2.`id`) FROM `messages` m2 WHERE m2.`conversation_id` = :c2)
                 ), 0),
                 cm.`last_read_at` = NULL
             WHERE cm.`conversation_id` = :c3 AND cm.`user_id` = :user',
            ['c1' => $conversationId, 'c2' => $conversationId, 'c3' => $conversationId, 'user' => $userId],
        );
    }

    public function setArchived(int $conversationId, int $userId, bool $archived): void
    {
        $this->connection->execute(
            'UPDATE `conversation_members`
             SET `archived_at` = ' . ($archived ? 'NOW()' : 'NULL') . '
             WHERE `conversation_id` = :c AND `user_id` = :user',
            ['c' => $conversationId, 'user' => $userId],
        );
    }

    /**
     * Un message non lu ramène la conversation dans la boîte de réception.
     */
    public function unarchiveAll(int $conversationId): void
    {
        $this->connection->execute(
            'UPDATE `conversation_members` SET `archived_at` = NULL WHERE `conversation_id` = :c',
            ['c' => $conversationId],
        );
    }

    /**
     * Conversations visibles d'un membre, filtrées par type.
     *
     * Les correspondants sont agrégés plutôt que joints : une conversation de
     * groupe compte plusieurs autres membres, et une jointure directe
     * dupliquerait la ligne autant de fois qu'il y a de participants.
     *
     * @param string $type "direct" ou "group"
     * @return array<int, array<string, mixed>>
     */
    public function listFor(int $userId, bool $archived, string $type, int $limit, int $offset): array
    {
        return $this->connection->select(
            'SELECT c.`id` AS `conversation_id`, c.`subject`, c.`type`, c.`last_message_at`,
                    (SELECT COUNT(*) FROM `conversation_members` mc
                        WHERE mc.`conversation_id` = c.`id`) AS `member_count`,
                    (SELECT m.`content` FROM `messages` m
                        WHERE m.`conversation_id` = c.`id`
                        ORDER BY m.`id` DESC LIMIT 1) AS `last_content`,
                    (SELECT COUNT(*) FROM `messages` mm
                        WHERE mm.`conversation_id` = c.`id`
                          AND mm.`id` > COALESCE(cm.`last_read_message_id`, 0)) AS `unread_count`,
                    (SELECT GROUP_CONCAT(pu.`username` ORDER BY pu.`username` SEPARATOR ", ")
                        FROM `conversation_members` pm
                        JOIN `users` pu ON pu.`id` = pm.`user_id`
                        WHERE pm.`conversation_id` = c.`id`
                          AND pm.`user_id` <> cm.`user_id`) AS `partner_names`,
                    cm.`pinned_at`,
                    (SELECT au.`avatar_path`
                        FROM `conversation_members` am
                        JOIN `users` au ON au.`id` = am.`user_id`
                        WHERE am.`conversation_id` = c.`id`
                          AND am.`user_id` <> cm.`user_id`
                        ORDER BY am.`id` ASC LIMIT 1) AS `partner_avatar`
             FROM `conversation_members` cm
             JOIN `conversations` c ON c.`id` = cm.`conversation_id`
             WHERE cm.`user_id` = :user_id
               AND c.`type` = :type
               AND cm.`archived_at` IS ' . ($archived ? 'NOT NULL' : 'NULL') . '
             ORDER BY cm.`pinned_at` IS NULL, cm.`pinned_at` DESC,
                      c.`last_message_at` DESC, c.`id` DESC
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            ['user_id' => $userId, 'type' => $type],
        );
    }

    public function countForList(int $userId, bool $archived, string $type): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*)
             FROM `conversation_members` cm
             JOIN `conversations` c ON c.`id` = cm.`conversation_id`
             WHERE cm.`user_id` = :user_id
               AND c.`type` = :type
               AND cm.`archived_at` IS ' . ($archived ? 'NOT NULL' : 'NULL'),
            ['user_id' => $userId, 'type' => $type],
        );
    }

    /**
     * Non lus, sur les conversations visibles uniquement.
     */
    public function unreadCount(int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*)
             FROM `messages` m
             JOIN `conversation_members` cm
                ON cm.`conversation_id` = m.`conversation_id` AND cm.`user_id` = :user_id
             WHERE m.`id` > COALESCE(cm.`last_read_message_id`, 0)
               AND cm.`archived_at` IS NULL',
            ['user_id' => $userId],
        );
    }

    /**
     * Non lus d'une seule conversation, pour son badge.
     */
    public function unreadCountFor(int $conversationId, int $userId): int
    {
        return (int) $this->connection->scalar(
            'SELECT COUNT(*)
             FROM `messages`
             WHERE `conversation_id` = :c
               AND `id` > COALESCE(
                   (SELECT `last_read_message_id` FROM `conversation_members`
                    WHERE `conversation_id` = :c2 AND `user_id` = :user),
                   0
               )',
            ['c' => $conversationId, 'c2' => $conversationId, 'user' => $userId],
        );
    }

    /**
     * Membres de la conversation, hors l'utilisateur donné.
     *
     * L'état de lecture du correspondant (dernier message lu et son heure)
     * permet d'afficher l'accusé « Vu » sur les propres messages.
     *
     * @return array<int, array{user_id: int, username: string, last_read_message_id: int|null, last_read_at: string|null}>
     */
    public function partners(int $conversationId, int $userId): array
    {
        return $this->connection->select(
            'SELECT other.`user_id`, u.`username`,
                    other.`last_read_message_id`, other.`last_read_at`
             FROM `conversation_members` other
             JOIN `users` u ON u.`id` = other.`user_id`
             WHERE other.`conversation_id` = :c AND other.`user_id` <> :user',
            ['c' => $conversationId, 'user' => $userId],
        );
    }

    public function remove(int $conversationId, int $userId): void
    {
        $this->connection->execute(
            'DELETE FROM `conversation_members`
             WHERE `conversation_id` = :c AND `user_id` = :user',
            ['c' => $conversationId, 'user' => $userId],
        );
    }
}
