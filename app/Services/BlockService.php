<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Repositories\UserBlockRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Blocage entre membres.
 *
 * Recours immédiat, à la main de chacun, en attendant qu'un signalement soit
 * traité par le staff. Le blocage est unilatéral mais son effet est réciproque :
 * dès qu'il existe dans un sens, plus aucun message ne passe dans l'autre non
 * plus — sinon la personne écartée garderait un moyen d'atteindre celle qui
 * l'a bloquée.
 */
final class BlockService
{
    public function __construct(
        private readonly UserBlockRepository $blocks,
        private readonly UserRepository $users,
        private readonly PreferenceService $preferences,
    ) {
    }

    /**
     * @return string Message de confirmation.
     */
    public function block(int $userId, string $username): string
    {
        $target = $this->users->findByUsername($username);

        if ($target === null) {
            throw new ForbiddenException('Aucun membre ne porte ce pseudo.');
        }

        if ($target->id === $userId) {
            throw new ForbiddenException('Vous ne pouvez pas vous bloquer vous-même.');
        }

        $this->blocks->block($userId, $target->id);

        return sprintf('%s ne peut plus vous écrire.', $target->username);
    }

    public function unblock(int $userId, int $blockedId): void
    {
        $this->blocks->unblock($userId, $blockedId);
    }

    /**
     * Un échange est-il impossible entre ces deux comptes ?
     */
    public function isBlocked(int $a, int $b): bool
    {
        return $this->blocks->blockedBetween($a, $b);
    }

    /**
     * Refuse l'échange si un blocage existe.
     *
     * Le message est volontairement neutre : il ne dit pas qui a bloqué qui,
     * pour ne pas transformer une protection en information exploitable.
     */
    public function assertCanReach(int $userId, int $targetId): void
    {
        if ($this->blocks->blockedBetween($userId, $targetId)) {
            throw new ForbiddenException('Vous ne pouvez pas écrire à ce membre.');
        }

        // Même message que pour un blocage : distinguer les deux cas
        // révélerait un réglage privé du destinataire.
        if ($this->preferences->get($targetId, 'privacy.messages_from') === 'none') {
            throw new ForbiddenException('Vous ne pouvez pas écrire à ce membre.');
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listFor(int $userId): array
    {
        return $this->blocks->listFor($userId);
    }
}
