<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Messages;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Text\Markdown;
use AtlasTorrent\Repositories\MessageConversationRepository;
use AtlasTorrent\Repositories\MessageMemberRepository;
use AtlasTorrent\Repositories\MessageRepository;
use AtlasTorrent\Repositories\ModuleBanRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BlockService;
use AtlasTorrent\Services\NotificationService;

/**
 * Écriture de la messagerie privée : ouverture, réponse, correction.
 *
 * Toute l'écriture passe par des transactions, et l'appartenance à la
 * conversation est vérifiée avant chaque action (ConversationAccess).
 *
 * **Un message ne se supprime pas, il se corrige.** Effacer un propos après
 * coup laisserait un fil incohérent pour les autres membres et permettrait de
 * réécrire un échange ; une correction, elle, reste signalée.
 *
 * La lecture relève de MessageInboxService, la composition des groupes de
 * ConversationMembershipService.
 */
final class MessageService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ConversationAccess $access,
        private readonly MessageConversationRepository $conversations,
        private readonly MessageMemberRepository $members,
        private readonly MessageRepository $messages,
        private readonly MessageAttachmentService $attachments,
        private readonly UserRepository $users,
        private readonly NotificationService $notifier,
        private readonly BlockService $blocks,
        private readonly ModuleBanRepository $bans,
    ) {
    }

    /**
     * Un membre interdit de messagerie n'envoie plus de messages.
     *
     * La réception reste possible : l'interdiction coupe l'écriture, pas la
     * lecture d'un échange qui le concerne.
     */
    private function assertCanSend(int $userId): void
    {
        if ($this->bans->banned($userId, ModuleBanRepository::MODULE_MESSAGES)) {
            throw new ForbiddenException('Vous ne pouvez plus envoyer de messages privés.');
        }
    }

    /**
     * Ouvre une conversation et envoie le premier message.
     *
     * Un seul destinataire crée un échange privé ; plusieurs créent d'emblée un
     * groupe, dont l'auteur devient propriétaire.
     *
     * @param array<int, int> $recipientIds
     * @return int Identifiant de la conversation créée.
     */
    public function start(int $senderId, array $recipientIds, string $subject, string $content): int
    {
        $this->assertCanSend($senderId);

        $recipientIds = array_values(array_unique(array_filter(
            $recipientIds,
            static fn (int $id): bool => $id !== $senderId,
        )));

        if ($recipientIds === []) {
            throw new ForbiddenException('Indiquez au moins un destinataire autre que vous-même.');
        }

        if (count($recipientIds) + 1 > ConversationMembershipService::MAX_MEMBERS) {
            throw new ForbiddenException(
                sprintf('Un groupe ne peut pas dépasser %d membres.', ConversationMembershipService::MAX_MEMBERS)
            );
        }

        // Un blocage interdit d'ouvrir la conversation, dans un sens comme dans
        // l'autre.
        foreach ($recipientIds as $recipientId) {
            $this->blocks->assertCanReach($senderId, $recipientId);
        }

        $isGroup = count($recipientIds) > 1;
        $content = trim($content);
        $subject = trim($subject);

        return $this->connection->transaction(
            function () use ($senderId, $recipientIds, $subject, $content, $isGroup): int {
                $conversationId = $this->conversations->create($subject, $isGroup ? 'group' : 'direct');

                $this->members->add($conversationId, $senderId, $isGroup ? 'owner' : 'member');

                foreach ($recipientIds as $recipientId) {
                    $this->members->add($conversationId, $recipientId);
                }

                $messageId = $this->messages->add($conversationId, $senderId, $content);
                $this->attachments->linkToMessage($messageId, $senderId, $content);
                $this->conversations->refreshLastMessage($conversationId);
                $this->members->markRead($conversationId, $senderId, $messageId);

                foreach ($recipientIds as $recipientId) {
                    $this->notify($senderId, $recipientId, $conversationId, $messageId);
                }

                return $conversationId;
            }
        );
    }

    /**
     * Répond dans une conversation existante.
     *
     * @return int Identifiant du message créé.
     */
    public function reply(int $conversationId, int $senderId, string $content): int
    {
        $this->assertCanSend($senderId);
        $this->access->member($conversationId, $senderId);
        $content = trim($content);

        return $this->connection->transaction(function () use ($conversationId, $senderId, $content): int {
            $messageId = $this->messages->add($conversationId, $senderId, $content);
            $this->attachments->linkToMessage($messageId, $senderId, $content);
            $this->conversations->refreshLastMessage($conversationId);

            // Un message non lu ramène la conversation dans la boîte de tous.
            $this->members->unarchiveAll($conversationId);
            $this->members->markRead($conversationId, $senderId, $messageId);

            foreach ($this->members->partners($conversationId, $senderId) as $partner) {
                $this->notify($senderId, (int) $partner['user_id'], $conversationId, $messageId);
            }

            return $messageId;
        });
    }

    /**
     * Corrige un message dont on est l'auteur.
     *
     * Les messages de service ne sont pas modifiables : ils relatent un fait
     * survenu dans la conversation, pas un propos.
     */
    public function editMessage(int $conversationId, int $messageId, int $userId, string $content): void
    {
        $message = $this->ownMessage($conversationId, $messageId, $userId);

        if ((string) ($message['kind'] ?? 'user') !== 'user') {
            throw new ForbiddenException('Ce message ne peut pas être modifié.');
        }

        $content = trim($content);

        $this->connection->transaction(function () use ($messageId, $userId, $content): void {
            $this->messages->updateContent($messageId, $content);

            // Une image retirée du texte doit cesser d'être rattachée, une image
            // ajoutée doit l'être : on rejoue le rattachement sur le nouveau
            // contenu.
            $this->attachments->linkToMessage($messageId, $userId, $content);
        });
    }

    /**
     * Rendu Markdown côté serveur pour l'aperçu (aucun rendu navigateur).
     */
    public function preview(string $content): string
    {
        return (new Markdown())->render($content);
    }

    /**
     * Résout des pseudos en identifiants de comptes.
     *
     * Les pseudos inconnus sont retournés séparément plutôt qu'ignorés : une
     * faute de frappe doit être signalée, pas silencieusement écartée.
     *
     * @param array<int, string> $usernames
     * @return array{ids: array<int, int>, unknown: array<int, string>}
     */
    public function resolveRecipients(array $usernames): array
    {
        $ids = [];
        $unknown = [];

        foreach ($usernames as $username) {
            $username = trim($username);

            if ($username === '') {
                continue;
            }

            $user = $this->users->findByUsername($username);

            if ($user === null) {
                $unknown[] = $username;
                continue;
            }

            $ids[] = $user->id;
        }

        return ['ids' => array_values(array_unique($ids)), 'unknown' => $unknown];
    }

    /**
     * Message existant, appartenant à la conversation et à son auteur.
     *
     * @return array<string, mixed>
     */
    private function ownMessage(int $conversationId, int $messageId, int $userId): array
    {
        $this->access->member($conversationId, $userId);

        $message = $this->messages->findWithSender($messageId);

        if ($message === null || (int) $message['conversation_id'] !== $conversationId) {
            throw new NotFoundException();
        }

        if ((int) $message['sender_id'] !== $userId) {
            throw new ForbiddenException('Seul l’auteur peut modifier un message.');
        }

        return $message;
    }

    private function notify(int $actorId, int $recipientId, int $conversationId, int $messageId): void
    {
        $actorName = $this->users->findById($actorId)?->username ?? 'Un membre';

        $this->notifier->notify(
            $recipientId,
            'message',
            sprintf('Nouveau message de %s', $actorName),
            '/messages/' . $conversationId,
            $actorId,
            // Regroupé par conversation : c'est elle qu'on ouvre, pas un
            // message précis. Sans cela, chaque message créerait une entrée.
            'conversation',
            $conversationId,
        );
    }
}
