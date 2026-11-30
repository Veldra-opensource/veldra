<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\ChatMuteRepository;
use AtlasTorrent\Repositories\ChatRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\PermissionService;
use AtlasTorrent\Services\ReportService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Modération du chat global : mise sous silence et signalement.
 *
 * Un message de chat s'efface au bout de quelques jours : le signaler porte
 * donc sur son auteur, le texte cité dans le signalement. Le staff le traite
 * dans la file habituelle, même une fois le message purgé.
 */
final class ChatModerationService
{
    /** Durées proposées, en heures : 1 h, 24 h, 7 jours. */
    public const MUTE_HOURS = [1, 24, 168];

    public function __construct(
        private readonly ChatRepository $chat,
        private readonly ChatMuteRepository $mutes,
        private readonly PermissionService $permissions,
        private readonly NotificationService $notifications,
        private readonly ModerationLogService $log,
        private readonly ReportService $reports,
    ) {
    }

    /**
     * @return string Fin du silence.
     * @throws ForbiddenException|HttpException
     */
    public function mute(int $staffId, int $userId, int $hours): string
    {
        $this->assertModerator($staffId);

        if (!in_array($hours, self::MUTE_HOURS, true)) {
            throw new HttpException(422, 'Durée de silence inconnue.');
        }

        if ($userId === $staffId) {
            throw new ForbiddenException('Vous ne pouvez pas vous réduire vous-même au silence.');
        }

        $fin = $this->mutes->mute($userId, $hours);

        $this->notifications->notify(
            $userId,
            'chat.muted',
            sprintf(
                'Vous êtes réduit au silence dans le chat jusqu’au %s.',
                date('d/m à H\hi', (int) strtotime($fin)),
            ),
            '/',
            $staffId,
        );

        $this->log->record($staffId, 'chat.muted', 'user', $userId, sprintf('Silence de %d h dans le chat', $hours));

        return $fin;
    }

    /**
     * @throws ForbiddenException
     */
    public function unmute(int $staffId, int $userId): void
    {
        $this->assertModerator($staffId);
        $this->mutes->unmute($userId);
        $this->log->record($staffId, 'chat.unmuted', 'user', $userId, 'Fin du silence dans le chat');
    }

    /**
     * @return string Message de confirmation destiné au signaleur.
     * @throws ForbiddenException|NotFoundException
     */
    public function report(int $userId, int $messageId, string $reason): string
    {
        $message = $this->chat->findMessage($messageId) ?? throw new NotFoundException();

        if ((int) $message['user_id'] === $userId) {
            throw new ForbiddenException('Vous ne pouvez pas signaler votre propre message.');
        }

        return $this->reports->report(
            $userId,
            'user',
            (int) $message['user_id'],
            isset(ReportService::REASONS[$reason]) ? $reason : 'other',
            sprintf('Chat (%s) : « %s »', (string) $message['channel_name'], (string) $message['content']),
        );
    }

    /**
     * @throws ForbiddenException
     */
    private function assertModerator(int $staffId): void
    {
        if (!$this->permissions->has($staffId, ChatService::MODERATE_PERMISSION)) {
            throw new ForbiddenException('Réservé à la modération.');
        }
    }
}
