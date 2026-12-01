<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Pièces jointes des messages privés.
 *
 * Identique au forum pour le principe : une pièce est orpheline (message_id
 * NULL) tant que le message n'est pas publié, puis rattachée à la publication.
 * Le rattachement est borné à l'expéditeur : recopier l'URL d'une image ne
 * permet pas de rattacher le fichier d'un autre.
 */
final class MessageAttachmentRepository extends Repository
{
    protected string $table = 'message_attachments';

    /**
     * @param array{filename: string, mime: string, size_bytes: int, width: int|null, height: int|null} $file
     */
    public function create(int $senderId, array $file, string $originalName): int
    {
        return $this->insert([
            'sender_id' => $senderId,
            'filename' => $file['filename'],
            'original_name' => $originalName,
            'mime' => $file['mime'],
            'size_bytes' => $file['size_bytes'],
            'width' => $file['width'],
            'height' => $file['height'],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAccessibleByFilename(string $filename, int $userId): ?array
    {
        return $this->connection->selectOne(
            'SELECT a.id FROM message_attachments a
             LEFT JOIN messages m ON m.id = a.message_id
             LEFT JOIN conversation_members cm ON cm.conversation_id = m.conversation_id AND cm.user_id = :member
             WHERE a.filename = :filename
               AND (cm.user_id IS NOT NULL OR (a.message_id IS NULL AND a.sender_id = :sender))',
            ['filename' => $filename, 'member' => $userId, 'sender' => $userId],
        );
    }

    /**
     * Rattache à un message les images de l'expéditeur référencées dans son
     * contenu.
     *
     * @param array<int, string> $filenames
     */
    public function linkToMessage(int $messageId, int $senderId, array $filenames): void
    {
        if ($filenames === []) {
            return;
        }

        $placeholders = [];
        $bindings = ['message_id' => $messageId, 'sender_id' => $senderId];

        foreach (array_values($filenames) as $index => $filename) {
            $key = "f{$index}";
            $placeholders[] = ":{$key}";
            $bindings[$key] = $filename;
        }

        $this->connection->execute(
            'UPDATE `message_attachments`
             SET `message_id` = :message_id
             WHERE `sender_id` = :sender_id
               AND `message_id` IS NULL
               AND `filename` IN (' . implode(', ', $placeholders) . ')',
            $bindings,
        );
    }

    /**
     * @return array<int, string> Noms disque des pièces d'un message.
     */
    public function filenamesForMessage(int $messageId): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['filename'],
            $this->connection->select(
                'SELECT `filename` FROM `message_attachments` WHERE `message_id` = :m',
                ['m' => $messageId],
            ),
        );
    }

    /**
     * Noms disque des pièces d'une conversation : celles rattachées à ses
     * messages, plus les uploads en attente du membre qui la quitte.
     *
     * @return array<int, string>
     */
    public function filenamesForConversation(int $conversationId, int $leaverId): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['filename'],
            $this->connection->select(
                'SELECT a.`filename`
                 FROM `message_attachments` a
                 LEFT JOIN `messages` m ON m.`id` = a.`message_id`
                 WHERE m.`conversation_id` = :c
                    OR (a.`message_id` IS NULL AND a.`sender_id` = :leaver)',
                ['c' => $conversationId, 'leaver' => $leaverId],
            ),
        );
    }

    /**
     * Supprime les pièces d'une conversation (base et fichiers) — appelé quand
     * un membre la quitte : celles rattachées à ses messages, plus ses uploads
     * en attente. Celles du membre restant ne sont jamais touchées.
     *
     * @return array<int, string> Noms disque des pièces supprimées.
     */
    public function deleteByConversation(int $conversationId, int $leaverId): array
    {
        $filenames = $this->filenamesForConversation($conversationId, $leaverId);

        if ($filenames !== []) {
            $this->connection->execute(
                'DELETE a FROM `message_attachments` a
                 LEFT JOIN `messages` m ON m.`id` = a.`message_id`
                 WHERE m.`conversation_id` = :c
                    OR (a.`message_id` IS NULL AND a.`sender_id` = :leaver)',
                ['c' => $conversationId, 'leaver' => $leaverId],
            );
        }

        return $filenames;
    }

    /**
     * Pièces orphelines antérieures à une date : messages jamais publiés.
     *
     * @return array<int, string> Noms disque des pièces purgées.
     */
    public function purgeOrphans(string $olderThan): array
    {
        $rows = $this->connection->select(
            'SELECT `filename` FROM `message_attachments`
             WHERE `message_id` IS NULL AND `created_at` < :older_than',
            ['older_than' => $olderThan],
        );

        if ($rows === []) {
            return [];
        }

        $this->connection->execute(
            'DELETE FROM `message_attachments`
             WHERE `message_id` IS NULL AND `created_at` < :older_than',
            ['older_than' => $olderThan],
        );

        return array_map(static fn (array $row): string => (string) $row['filename'], $rows);
    }
}
