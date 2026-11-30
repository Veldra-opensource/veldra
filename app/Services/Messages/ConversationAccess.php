<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Messages;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\MessageConversationRepository;
use AtlasTorrent\Repositories\MessageMemberRepository;

/**
 * Contrôle d'accès aux conversations.
 *
 * Regroupe les gardes partagés par la messagerie et la gestion des groupes :
 * appartenance, existence, propriété. Les avoir en un seul endroit évite qu'une
 * action ajoutée plus tard oublie une vérification.
 */
final class ConversationAccess
{
    public function __construct(
        private readonly MessageConversationRepository $conversations,
        private readonly MessageMemberRepository $members,
    ) {
    }

    /**
     * Conversation existante, sinon 404.
     *
     * @return array<string, mixed>
     */
    public function conversation(int $conversationId): array
    {
        $conversation = $this->conversations->find($conversationId);

        if ($conversation === null) {
            throw new NotFoundException();
        }

        return $conversation;
    }

    /**
     * Appartenance du membre, sinon 404.
     *
     * Volontairement 404 et non 403 : répondre « interdit » confirmerait
     * l'existence d'une conversation à quelqu'un qui n'en fait pas partie.
     *
     * @return array<string, mixed>
     */
    public function member(int $conversationId, int $userId): array
    {
        $member = $this->members->findFor($conversationId, $userId);

        if ($member === null) {
            throw new NotFoundException('Cette conversation n’existe pas ou ne vous appartient pas.');
        }

        return $member;
    }

    /**
     * Membre propriétaire du groupe, sinon refus.
     *
     * @return array<string, mixed>
     */
    public function owner(int $conversationId, int $userId): array
    {
        $member = $this->member($conversationId, $userId);

        if (($member['role'] ?? 'member') !== 'owner') {
            throw new ForbiddenException('Seul le propriétaire du groupe peut effectuer cette action.');
        }

        return $member;
    }

    public function isOwner(int $conversationId, int $userId): bool
    {
        $member = $this->members->findFor($conversationId, $userId);

        return $member !== null && ($member['role'] ?? 'member') === 'owner';
    }
}
