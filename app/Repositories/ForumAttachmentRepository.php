<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Pièces jointes du forum.
 *
 * Une pièce jointe n'est rattachée à un message (post_id) qu'à la publication
 * de celui-ci : avant, elle est orpheline et purgée par nettoyage périodique.
 */
final class ForumAttachmentRepository extends Repository
{
    protected string $table = 'forum_attachments';

    /**
     * @param array{filename: string, mime: string, size_bytes: int, width: int|null, height: int|null} $file
     */
    public function create(int $userId, array $file, string $originalName): int
    {
        return $this->insert([
            'user_id' => $userId,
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
    public function findByFilename(string $filename): ?array
    {
        return $this->findBy(['filename' => $filename]);
    }

    /**
     * Rattache à un message les pièces de l'auteur référencées dans son contenu.
     *
     * La jointure ne lie que des pièces appartenant à l'auteur : un membre ne
     * peut pas rattacher le fichier d'un autre en recopiant son URL.
     *
     * @param array<int, string> $filenames
     */
    public function linkToPost(int $postId, int $userId, array $filenames): void
    {
        if ($filenames === []) {
            return;
        }

        $placeholders = [];
        $bindings = ['post_id' => $postId, 'user_id' => $userId];

        foreach (array_values($filenames) as $index => $filename) {
            $key = "f{$index}";
            $placeholders[] = ":{$key}";
            $bindings[$key] = $filename;
        }

        $this->connection->execute(
            'UPDATE `forum_attachments`
             SET `post_id` = :post_id
             WHERE `user_id` = :user_id
               AND `post_id` IS NULL
               AND `filename` IN (' . implode(', ', $placeholders) . ')',
            $bindings,
        );
    }

    /**
     * @return array<int, string> Noms disque des pièces d'un message.
     */
    public function filenamesForPost(int $postId): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['filename'],
            $this->connection->select(
                'SELECT `filename` FROM `forum_attachments` WHERE `post_id` = :post_id',
                ['post_id' => $postId],
            ),
        );
    }

    /**
     * Supprime les pièces d'un message et retourne leurs noms disque.
     *
     * @return array<int, string>
     */
    public function deleteByPost(int $postId): array
    {
        $filenames = $this->filenamesForPost($postId);

        $this->connection->execute(
            'DELETE FROM `forum_attachments` WHERE `post_id` = :post_id',
            ['post_id' => $postId],
        );

        return $filenames;
    }

    /**
     * Pièces orphelines antérieures à une date : uploads jamais publiés.
     *
     * @return array<int, string> Noms disque des pièces purgées.
     */
    public function purgeOrphans(string $olderThan): array
    {
        $rows = $this->connection->select(
            'SELECT `filename` FROM `forum_attachments`
             WHERE `post_id` IS NULL AND `created_at` < :older_than',
            ['older_than' => $olderThan],
        );

        if ($rows === []) {
            return [];
        }

        $this->connection->execute(
            'DELETE FROM `forum_attachments`
             WHERE `post_id` IS NULL AND `created_at` < :older_than',
            ['older_than' => $olderThan],
        );

        return array_map(static fn (array $row): string => (string) $row['filename'], $rows);
    }
}
