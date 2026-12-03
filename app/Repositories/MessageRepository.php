<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Messages d'une conversation.
 *
 * L'ordre du fil est l'ordre chronologique des identifiants : la pagination
 * et la lecture se font sur `id`, jamais sur des dates (sans ambiguïté en cas
 * d'horloges ou d'insertions rapprochées).
 */
final class MessageRepository extends Repository
{
    protected string $table = 'messages';

    public function add(int $conversationId, int $senderId, string $content, string $kind = 'user'): int
    {
        return $this->insert([
            'conversation_id' => $conversationId,
            'sender_id' => $senderId,
            'content' => $content,
            'kind' => $kind,
        ]);
    }

    /**
     * Réécrit le contenu d'un message et l'horodate comme modifié.
     *
     * L'horodatage est posé ici et non par l'appelant : un message corrigé doit
     * toujours porter la marque, sans exception possible.
     */
    public function updateContent(int $id, string $content): void
    {
        $this->connection->execute(
            'UPDATE `messages` SET `content` = :content, `edited_at` = NOW() WHERE `id` = :id',
            ['content' => $content, 'id' => $id],
        );
    }

    /**
     * Identifiant du dernier message de la conversation, ou 0 si vide.
     */
    public function latestId(int $conversationId): int
    {
        return (int) $this->connection->scalar(
            'SELECT `id` FROM `messages` WHERE `conversation_id` = :c ORDER BY `id` DESC LIMIT 1',
            ['c' => $conversationId],
        );
    }

    public function countForConversation(int $conversationId): int
    {
        return $this->count(['conversation_id' => $conversationId]);
    }

    /**
     * Message avec les informations de l'expéditeur, pour un fil.
     *
     * @return array<string, mixed>|null
     */
    public function findWithSender(int $id): ?array
    {
        return $this->connection->selectOne(
            'SELECT m.`id`, m.`conversation_id`, m.`sender_id`, m.`content`, m.`created_at`,
                    m.`edited_at`, m.`kind`,
                    u.`username` AS `sender_name`, u.`avatar_path` AS `sender_avatar`
             FROM `messages` m
             JOIN `users` u ON u.`id` = m.`sender_id`
             WHERE m.`id` = :id LIMIT 1',
            ['id' => $id],
        );
    }

    /**
     * Recherche dans les conversations d'un membre.
     *
     * La jointure sur l'appartenance est la garantie d'isolement : on ne peut
     * pas trouver un message d'une conversation dont on ne fait pas partie,
     * même en connaissant son contenu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $userId, string $pattern, int $limit): array
    {
        $like = '%' . addcslashes($pattern, '\\%_') . '%';

        return $this->connection->select(
            'SELECT m.`id`, m.`conversation_id`, m.`content`, m.`created_at`,
                    c.`subject`, c.`type`,
                    u.`username` AS `sender_name`
             FROM `messages` m
             JOIN `conversation_members` cm
                ON cm.`conversation_id` = m.`conversation_id` AND cm.`user_id` = :user_id
             JOIN `conversations` c ON c.`id` = m.`conversation_id`
             JOIN `users` u ON u.`id` = m.`sender_id`
             WHERE m.`kind` = "user" AND m.`content` LIKE :q
             ORDER BY m.`id` DESC
             LIMIT ' . max(1, $limit),
            ['user_id' => $userId, 'q' => $like],
        );
    }

    public function countSearch(int $userId, string $pattern): int
    {
        $like = '%' . addcslashes($pattern, '\\%_') . '%';

        return (int) $this->connection->scalar(
            'SELECT COUNT(*)
             FROM `messages` m
             JOIN `conversation_members` cm
                ON cm.`conversation_id` = m.`conversation_id` AND cm.`user_id` = :user_id
             WHERE m.`kind` = "user" AND m.`content` LIKE :q',
            ['user_id' => $userId, 'q' => $like],
        );
    }

    /**
     * Page du fil, du plus ancien au plus récent, ou l'inverse si demandé.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paginate(int $conversationId, int $limit, int $offset, bool $newestFirst = false): array
    {
        $direction = $newestFirst ? 'DESC' : 'ASC';


        return $this->connection->select(
            'SELECT m.`id`, m.`conversation_id`, m.`sender_id`, m.`content`, m.`created_at`,
                    m.`edited_at`, m.`kind`,
                    u.`username` AS `sender_name`, u.`avatar_path` AS `sender_avatar`
             FROM `messages` m
             JOIN `users` u ON u.`id` = m.`sender_id`
             WHERE m.`conversation_id` = :c
             ORDER BY m.`id` ' . $direction . '
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            ['c' => $conversationId],
        );
    }
}
