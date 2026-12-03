<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\Mobile\MobileAchievementService;
use AtlasTorrent\Services\Api\ApiContext;
use AtlasTorrent\Services\Community\ChatModerationService;
use AtlasTorrent\Services\Community\ChatService;

/**
 * Chat global, côté application mobile.
 *
 * Mêmes règles que le panneau du site : ChatService décide de tout (droits,
 * silence, anti-flood, longueur, mentions). Ce contrôleur ne fait que
 * traduire en JSON pour un compte authentifié par session mobile.
 */
final class MobileChatController
{
    public function __construct(
        private readonly ApiContext $context,
        private readonly ChatService $chat,
        private readonly ChatModerationService $moderation,
        private readonly UserRepository $users,
        private readonly MobileAchievementService $achievements,
    ) {
    }

    public function channels(): Response
    {
        $userId = $this->context->requireUserId();
        $fin = $this->chat->mutedUntil($userId);

        return new JsonResponse([
            'channels' => $this->chat->channels(),
            'me' => $this->users->findById($userId)?->username ?? '',
            'can_post' => $this->chat->canPost($userId),
            'can_moderate' => $this->chat->canModerate($userId),
            'muted_until' => $fin,
            'reactions' => ChatService::REACTIONS,
            'mute_hours' => ChatModerationService::MUTE_HOURS,
            'max_length' => ChatService::MAX_LENGTH,
            'history' => ChatService::HISTORY,
        ]);
    }

    public function messages(Request $request): Response
    {
        $userId = $this->context->requireUserId();
        $slug = (string) $request->route('channel');
        $visibles = array_map('intval', array_filter(explode(',', $request->string('ids'))));

        return $this->attempt(function () use ($request, $slug, $visibles, $userId): array {
            $messages = $this->chat->messages(
                $userId,
                $slug,
                (int) $request->string('after'),
                (int) $request->string('before'),
            );
            $ids = [...$visibles, ...array_column($messages, 'id')];

            return [
                'messages' => $messages,
                'existing' => $this->chat->stillThere($slug, $visibles),
                'reactions' => (object) $this->chat->reactionsFor($ids, $userId),
                'online' => (object) $this->chat->online($userId, $slug),
            ];
        });
    }

    public function send(Request $request): Response
    {
        return $this->attempt(fn (): array => [
            'message' => $this->chat->post(
                $this->context->requireUserId(),
                (string) $request->route('channel'),
                $request->string('content'),
            ),
        ]);
    }

    public function react(Request $request): Response
    {
        $id = (int) $request->route('id');

        return $this->attempt(function () use ($request, $id): array {
            $userId = $this->context->requireUserId();
            $emoji = $request->string('emoji');
            $reactions = $this->chat->react($userId, $id, $emoji);

            // Seule une réaction posée compte (pas celle qu'on retire).
            $posee = array_filter($reactions, static fn (array $r): bool => $r['emoji'] === $emoji && $r['mine']) !== [];
            $succes = $posee ? $this->achievements->chatReaction($userId) : null;

            return ['id' => $id, 'reactions' => $reactions, 'achievements' => $succes !== null ? [$succes] : []];
        });
    }

    public function destroy(Request $request): Response
    {
        return $this->attempt(function () use ($request): array {
            $this->chat->delete($this->context->requireUserId(), (int) $request->route('id'));

            return ['ok' => true];
        });
    }

    public function report(Request $request): Response
    {
        return $this->attempt(fn (): array => [
            'message' => $this->moderation->report(
                $this->context->requireUserId(),
                (int) $request->route('id'),
                $request->string('reason'),
            ),
        ]);
    }

    public function mute(Request $request): Response
    {
        return $this->attempt(fn (): array => [
            'until' => $this->moderation->mute(
                $this->context->requireUserId(),
                (int) $request->route('userId'),
                (int) $request->string('hours'),
            ),
        ]);
    }

    public function unmute(Request $request): Response
    {
        return $this->attempt(function () use ($request): array {
            $this->moderation->unmute($this->context->requireUserId(), (int) $request->route('userId'));

            return ['ok' => true];
        });
    }

    /**
     * Les refus prévus deviennent des réponses JSON lisibles par l'application.
     *
     * @param callable(): array<string, mixed> $action
     */
    private function attempt(callable $action): Response
    {
        try {
            return new JsonResponse($action());
        } catch (NotFoundException) {
            return new JsonResponse(['error' => 'introuvable', 'message' => 'Salon ou message introuvable.'], 404);
        } catch (ForbiddenException $refus) {
            return new JsonResponse(['error' => 'interdit', 'message' => $refus->getMessage()], 403);
        } catch (HttpException $refus) {
            return new JsonResponse(['error' => 'refuse', 'message' => $refus->getMessage()], $refus->status());
        }
    }
}
