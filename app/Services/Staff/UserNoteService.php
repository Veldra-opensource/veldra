<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\UserNoteRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Notes internes du staff sur les membres.
 *
 * Semblables aux notes de signalement, mais attachées à un membre pour
 * suivre son dossier dans la durée. Visibles du staff uniquement.
 */
final class UserNoteService
{
    public function __construct(
        private readonly UserNoteRepository $notes,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * Notes d'un membre.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        $this->assertUserExists($userId);

        return $this->notes->forUser($userId);
    }

    public function add(int $userId, int $authorId, string $note): int
    {
        $this->assertUserExists($userId);

        $note = trim($note);

        if ($note === '') {
            throw new ForbiddenException('Une note vide n\'a pas de sens.');
        }

        return $this->notes->add($userId, $authorId, $note);
    }

    public function delete(int $noteId): void
    {
        $this->notes->delete($noteId);
    }

    private function assertUserExists(int $userId): void
    {
        if ($this->users->findById($userId) === null) {
            throw new ForbiddenException('Membre introuvable.');
        }
    }
}
