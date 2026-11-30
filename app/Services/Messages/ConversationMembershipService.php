<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Messages;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\MessageConversationRepository;
use AtlasTorrent\Repositories\MessageMemberRepository;
use AtlasTorrent\Repositories\MessageRepository;
use AtlasTorrent\Repositories\NotificationRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BlockService;
use AtlasTorrent\Services\NotificationService;

/**
 * Composition des conversations : membres, groupes, archivage, départ.
 *
 * Ajouter quelqu'un à un échange à deux le transforme en groupe — c'est le seul
 * chemin de création d'un groupe, ce qui évite d'avoir deux mécaniques
 * parallèles à maintenir.
 *
 * Répartition des droits : **tout membre peut inviter**, car une conversation
 * privée n'est pas un espace administré ; en revanche **seul le propriétaire**
 * retire un membre ou renomme le groupe, sinon n'importe qui pourrait vider le
 * groupe d'un autre.
 */
final class ConversationMembershipService
{
    /** Plafond de membres, pour qu'un groupe reste lisible et notifiable. */
    public const MAX_MEMBERS = 20;

    public function __construct(
        private readonly Connection $connection,
        private readonly ConversationAccess $access,
        private readonly MessageConversationRepository $conversations,
        private readonly MessageMemberRepository $members,
        private readonly MessageRepository $messages,
        private readonly MessageAttachmentService $attachments,
        private readonly NotificationRepository $notifications,
        private readonly NotificationService $notifier,
        private readonly UserRepository $users,
        private readonly BlockService $blocks,
    ) {
    }

    /**
     * Membres d'une conversation, propriétaire en tête.
     *
     * @return array<int, array<string, mixed>>
     */
    public function members(int $conversationId, int $userId): array
    {
        $this->access->member($conversationId, $userId);

        return $this->members->membersOf($conversationId);
    }

    /**
     * Ajoute un membre, en transformant l'échange en groupe si nécessaire.
     *
     * @return string Message de confirmation destiné à l'utilisateur.
     */
    public function addMember(int $conversationId, int $actorId, string $username): string
    {
        $this->access->member($conversationId, $actorId);

        $invited = $this->users->findByUsername(trim($username));

        if ($invited === null) {
            throw new NotFoundException('Aucun membre ne porte ce pseudo.');
        }

        if ($this->members->findFor($conversationId, $invited->id) !== null) {
            throw new ForbiddenException(sprintf('%s fait déjà partie de la conversation.', $invited->username));
        }

        // On ne fait pas entrer quelqu'un dans une conversation où se trouve
        // une personne qu'il a bloquée, ou qui l'a bloqué.
        foreach ($this->members->userIds($conversationId) as $memberId) {
            $this->blocks->assertCanReach($invited->id, $memberId);
        }

        if ($this->members->countFor($conversationId) >= self::MAX_MEMBERS) {
            throw new ForbiddenException(
                sprintf('Un groupe ne peut pas dépasser %d membres.', self::MAX_MEMBERS)
            );
        }

        $actorName = $this->users->findById($actorId)?->username ?? 'Un membre';

        $this->connection->transaction(function () use ($conversationId, $actorId, $invited, $actorName): void {
            // Le premier ajout fait basculer l'échange en groupe, et son auteur
            // en devient propriétaire : sans cela, personne ne pourrait le gérer.
            if ((string) $this->access->conversation($conversationId)['type'] === 'direct') {
                $this->conversations->promoteToGroup($conversationId);
                $this->members->setRole($conversationId, $actorId, 'owner');
            }

            $this->members->add($conversationId, $invited->id);

            $this->system(
                $conversationId,
                $actorId,
                sprintf('%s a ajouté %s à la conversation.', $actorName, $invited->username),
            );

            $this->notifier->notify(
                $invited->id,
                'message',
                sprintf('%s vous a ajouté à une conversation', $actorName),
                '/messages/' . $conversationId,
                $actorId,
                'conversation',
                $conversationId,
            );
        });

        return sprintf('%s a été ajouté à la conversation.', $invited->username);
    }

    /**
     * Retire un membre du groupe. Réservé au propriétaire.
     */
    public function removeMember(int $conversationId, int $actorId, int $targetId): string
    {
        $this->access->owner($conversationId, $actorId);

        if ($actorId === $targetId) {
            throw new ForbiddenException('Utilisez « Quitter » pour sortir de la conversation.');
        }

        $this->access->member($conversationId, $targetId);

        $target = $this->users->findById($targetId);
        $targetName = $target?->username ?? 'Un membre';
        $actorName = $this->users->findById($actorId)?->username ?? 'Un membre';

        $this->connection->transaction(function () use ($conversationId, $actorId, $targetId, $actorName, $targetName): void {
            $this->members->remove($conversationId, $targetId);

            $this->system(
                $conversationId,
                $actorId,
                sprintf('%s a retiré %s de la conversation.', $actorName, $targetName),
            );
        });

        return sprintf('%s a été retiré de la conversation.', $targetName);
    }

    /**
     * Renomme le groupe. Réservé au propriétaire.
     */
    public function rename(int $conversationId, int $actorId, string $subject): void
    {
        $this->access->owner($conversationId, $actorId);

        $subject = trim($subject);
        $actorName = $this->users->findById($actorId)?->username ?? 'Un membre';

        $this->connection->transaction(function () use ($conversationId, $actorId, $subject, $actorName): void {
            $this->conversations->rename($conversationId, $subject);

            $this->system(
                $conversationId,
                $actorId,
                $subject === ''
                    ? sprintf('%s a retiré le nom du groupe.', $actorName)
                    : sprintf('%s a renommé le groupe en « %s ».', $actorName, $subject),
            );
        });
    }

    /**
     * Transfère la propriété à un autre membre. Réservé au propriétaire.
     */
    public function transferOwnership(int $conversationId, int $actorId, int $targetId): string
    {
        $this->access->owner($conversationId, $actorId);
        $this->access->member($conversationId, $targetId);

        $targetName = $this->users->findById($targetId)?->username ?? 'Un membre';
        $actorName = $this->users->findById($actorId)?->username ?? 'Un membre';

        $this->connection->transaction(function () use ($conversationId, $actorId, $targetId, $actorName, $targetName): void {
            $this->members->setRole($conversationId, $actorId, 'member');
            $this->members->setRole($conversationId, $targetId, 'owner');

            $this->system(
                $conversationId,
                $actorId,
                sprintf('%s a confié la gestion du groupe à %s.', $actorName, $targetName),
            );
        });

        return sprintf('%s gère désormais le groupe.', $targetName);
    }

    /**
     * Épingle une conversation en tête de sa boîte.
     *
     * Propre à chaque membre : ce qui compte pour l'un ne compte pas pour
     * l'autre.
     */
    public function setPinned(int $conversationId, int $userId, bool $pinned): void
    {
        $this->access->member($conversationId, $userId);
        $this->members->setPinned($conversationId, $userId, $pinned);
    }

    /**
     * Remet la conversation en non lue, pour y revenir plus tard.
     */
    public function markUnread(int $conversationId, int $userId): void
    {
        $this->access->member($conversationId, $userId);
        $this->members->markUnread($conversationId, $userId);
    }

    /** Archive une conversation pour un membre : elle quitte sa boîte. */
    public function archive(int $conversationId, int $userId): void
    {
        $this->access->member($conversationId, $userId);
        $this->members->setArchived($conversationId, $userId, true);
    }

    public function unarchive(int $conversationId, int $userId): void
    {
        $this->access->member($conversationId, $userId);
        $this->members->setArchived($conversationId, $userId, false);
    }

    /**
     * Quitte un groupe.
     *
     * Réservé aux groupes : on ne quitte que ce qu'on a rejoint. Un échange à
     * deux n'a pas de porte de sortie — le masquer relève de l'archivage, qui
     * ne prive pas le correspondant de l'historique commun.
     *
     * Le propriétaire qui part transmet la gestion au membre le plus ancien :
     * un groupe ne doit jamais se retrouver sans personne pour l'administrer.
     * La conversation n'est purgée que lorsque le dernier membre s'en va.
     */
    public function leave(int $conversationId, int $userId): void
    {
        $this->access->member($conversationId, $userId);

        // Vérifié côté serveur et pas seulement masqué dans l'interface : la
        // route reste appelable par une requête forgée.
        if ((string) $this->access->conversation($conversationId)['type'] !== 'group') {
            throw new ForbiddenException(
                'Une conversation privée ne se quitte pas : archivez-la pour la retirer de votre boîte.'
            );
        }

        $userName = $this->users->findById($userId)?->username ?? 'Un membre';
        $wasOwner = $this->access->isOwner($conversationId, $userId);

        $this->connection->transaction(function () use ($conversationId, $userId, $userName, $wasOwner): void {
            $successor = $this->members->oldestMemberExcept($conversationId, $userId);

            $this->attachments->deleteConversationAttachments($conversationId, $userId);
            $this->members->remove($conversationId, $userId);

            if ($successor === null) {
                $this->notifications->deleteForConversation($conversationId);
                $this->conversations->delete($conversationId);

                return;
            }

            if ($wasOwner) {
                $this->members->setRole($conversationId, $successor, 'owner');
            }

            $this->system($conversationId, $userId, sprintf('%s a quitté la conversation.', $userName));
        });
    }

    /**
     * Message de service, affiché dans le fil et non modifiable.
     *
     * L'expéditeur reste l'auteur de l'action : la clé étrangère l'exige, et
     * cela permet d'attribuer l'événement sans table supplémentaire.
     */
    private function system(int $conversationId, int $actorId, string $text): void
    {
        $this->messages->add($conversationId, $actorId, $text, 'system');
        $this->conversations->refreshLastMessage($conversationId);
        $this->members->unarchiveAll($conversationId);
    }
}
