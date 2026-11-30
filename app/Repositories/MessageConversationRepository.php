<?php

declare(strict_types=1);

namespace AtlasTorrent\Repositories;

use AtlasTorrent\Core\Database\Repository;

/**
 * Conversations de la messagerie privée.
 *
 * Une conversation porte un objet optionnel et l'horodatage de son dernier
 * message, qui pilote le tri de la boîte de réception.
 */
final class MessageConversationRepository extends Repository
{
    protected string $table = 'conversations';

    public function create(string $subject, string $type = 'direct'): int
    {
        return $this->insert(['subject' => $subject, 'type' => $type]);
    }

    /**
     * Bascule une conversation privée en groupe.
     *
     * Sans retour possible : un groupe redevenu à deux membres reste un groupe,
     * pour ne pas changer le sens d'un échange dans le dos de ses membres.
     */
    public function promoteToGroup(int $conversationId): void
    {
        $this->connection->execute(
            'UPDATE `conversations` SET `type` = "group" WHERE `id` = :id AND `type` = "direct"',
            ['id' => $conversationId],
        );
    }

    public function rename(int $conversationId, string $subject): void
    {
        $this->connection->execute(
            'UPDATE `conversations` SET `subject` = :subject WHERE `id` = :id',
            ['subject' => $subject, 'id' => $conversationId],
        );
    }

    /**
     * Actualise la date du dernier message à partir des messages présents.
     */
    public function refreshLastMessage(int $conversationId): void
    {
        $this->connection->execute(
            'UPDATE `conversations`
             SET `last_message_at` = (
                 SELECT MAX(`created_at`) FROM `messages` WHERE `conversation_id` = :inner
             )
             WHERE `id` = :outer',
            ['inner' => $conversationId, 'outer' => $conversationId],
        );
    }
}
