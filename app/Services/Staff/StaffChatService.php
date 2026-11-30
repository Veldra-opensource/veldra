<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\StaffMessageRepository;

/**
 * Chat interne du staff — couche service.
 *
 * Orchestre les messages, la présence et les lectures. Le chiffrement
 * est transparent : il se fait dans le repository.
 */
final class StaffChatService
{
    public function __construct(
        private readonly StaffMessageRepository $messages,
    ) {
    }

    /* ── Messages ─────────────────────────────────────────────────────────── */

    public function recent(int $limit = 80): array
    {
        return $this->messages->recent($limit);
    }

    public function since(int $lastId): array
    {
        return $this->messages->since($lastId);
    }

    public function post(int $authorId, string $content): int
    {
        $content = trim($content);
        if ($content === '') {
            throw new ForbiddenException('Un message vide ne s\'envoie pas.');
        }
        return $this->messages->add($authorId, $content);
    }

    public function remove(int $messageId, int $userId, bool $canDeleteAny): bool
    {
        return $canDeleteAny
            ? $this->messages->deleteById($messageId) > 0
            : $this->messages->deleteOwned($messageId, $userId);
    }

    public function search(string $query, int $limit = 40): array
    {
        $query = trim($query);
        return $query === '' ? [] : $this->messages->search($query, $limit);
    }

    public function latestId(): int
    {
        return $this->messages->latestId();
    }

    /* ── Présence ─────────────────────────────────────────────────────────── */

    public function heartbeat(int $userId): void
    {
        $this->messages->touchPresence($userId);
    }

    public function setTyping(int $userId, bool $typing): void
    {
        $this->messages->setTyping($userId, $typing);
    }

    public function onlineUsers(): array
    {
        return $this->messages->onlineUsers();
    }

    /* ── Lectures ─────────────────────────────────────────────────────────── */

    public function markRead(int $userId, int $messageId): void
    {
        $this->messages->markRead($userId, $messageId);
    }

    public function readersOf(int $messageId): array
    {
        return $this->messages->readersOf($messageId);
    }

    public function lastReadId(int $userId): int
    {
        return $this->messages->lastReadId($userId);
    }

    /* ── Pièces jointes ──────────────────────────────────────────────────── */

    public function attachmentsForMessages(array $messageIds): array
    {
        return $this->messages->attachmentsForMessages($messageIds);
    }
}
