<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Api\Mobile;

use AtlasTorrent\Controllers\Messages\MessageController;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\JsonResponse;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Services\Messages\ConversationMembershipService;
use AtlasTorrent\Services\Messages\MessageInboxService;
use AtlasTorrent\Services\Messages\MessageService;
use AtlasTorrent\Services\Mobile\MobileGuard;
use AtlasTorrent\Services\Mobile\MobilePresenter;

/**
 * Messagerie privée, côté application mobile.
 *
 * Mêmes services et même limite d'envoi que la messagerie du site : le
 * compteur anti-flood est partagé, écrire depuis le téléphone ne double pas
 * le quota.
 */
final class MobileMessageController
{
    private const PERMISSION = 'message.send';

    public function __construct(
        private readonly MobileGuard $guard,
        private readonly MobilePresenter $present,
        private readonly MessageService $messages,
        private readonly MessageInboxService $inbox,
        private readonly RateLimiter $limiter,
        private readonly ConversationMembershipService $membership,
    ) {
    }

    /**
     * Corrige un de ses messages (la suppression n'existe pas, comme sur le site).
     */
    public function edit(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $data = Validator::make($request->all(), ['content' => MessageController::RULES_CONTENT])->validate();
        $this->messages->editMessage((int) $request->route('id'), (int) $request->route('messageId'), $userId, (string) $data['content']);

        return new JsonResponse(['ok' => true]);
    }

    public function search(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $resultats = $this->inbox->search($userId, mb_substr(trim($request->string('q')), 0, 100));

        return new JsonResponse([
            'items' => array_map(static fn (array $r): array => [
                'conversation_id' => (int) ($r['conversation_id'] ?? 0),
                'subject' => (string) ($r['subject'] ?? ''),
                'author' => (string) ($r['sender_name'] ?? ''),
                'preview' => (string) ($r['preview'] ?? ''),
                'created_at' => (string) ($r['created_at'] ?? ''),
            ], $resultats['items']),
        ]);
    }

    /**
     * Actions sur une conversation, une par une comme les boutons du site :
     * épingler, marquer non lu, archiver, désarchiver, quitter, renommer,
     * ajouter, retirer, transférer. Les droits (propriétaire du groupe…)
     * restent vérifiés par ConversationMembershipService.
     */
    public function action(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $id = (int) $request->route('id');
        $cible = (int) $request->string('user_id');
        $message = null;

        match ((string) $request->route('action')) {
            'epingler' => $this->membership->setPinned($id, $userId, $request->string('etat') !== 'off'),
            'non-lu' => $this->membership->markUnread($id, $userId),
            'archiver' => $this->membership->archive($id, $userId),
            'desarchiver' => $this->membership->unarchive($id, $userId),
            'quitter' => $this->membership->leave($id, $userId),
            'renommer' => $this->membership->rename($id, $userId, mb_substr(trim($request->string('subject')), 0, 190)),
            'ajouter' => $message = $this->membership->addMember($id, $userId, mb_substr(trim($request->string('username')), 0, 32)),
            'retirer' => $message = $this->membership->removeMember($id, $userId, $cible),
            'transferer' => $message = $this->membership->transferOwnership($id, $userId, $cible),
            default => throw new \AtlasTorrent\Core\Exceptions\NotFoundException(),
        };

        return new JsonResponse(['ok' => true, 'message' => $message]);
    }

    public function index(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $archives = $request->string('archives') === '1';
        $page = max(1, (int) $request->query('page', 1));
        $listes = $archives
            ? $this->inbox->archived($userId, $page, $page)
            : $this->inbox->inbox($userId, $page, $page);

        return new JsonResponse([
            'unread' => $this->inbox->unreadCount($userId),
            'direct' => $this->listing($listes['direct']),
            'group' => $this->listing($listes['group']),
        ]);
    }

    public function show(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $page = (int) $request->query('page', 0);
        $id = (int) $request->route('id');

        // Sans page précisée, on ouvre la dernière : c'est là que sont les
        // nouveaux messages.
        if ($page < 1) {
            $page = $this->inbox->pageCount($id);
        }

        $thread = $this->inbox->thread($id, $userId, $page);

        return new JsonResponse(
            $this->present->thread($thread, $this->inbox->title($thread['conversation'], $thread['members'])),
        );
    }

    public function reply(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $data = Validator::make($request->all(), ['content' => MessageController::RULES_CONTENT])->validate();

        $this->assertNotFlooding($userId);
        $id = $this->messages->reply((int) $request->route('id'), $userId, (string) $data['content']);
        $this->limiter->hit('messages:' . $userId, MessageController::SEND_WINDOW);

        return new JsonResponse(['id' => $id]);
    }

    public function store(Request $request): Response
    {
        $userId = $this->guard->require(self::PERMISSION);
        $data = Validator::make($request->all(), [
            'recipients' => 'required|string|min:3|max:700',
            'subject' => MessageController::RULES_SUBJECT,
            'content' => MessageController::RULES_CONTENT,
        ], [
            'recipients.required' => 'Indiquez au moins un destinataire.',
        ])->validate();

        $noms = array_values(array_filter(
            array_map(trim(...), preg_split('/[,;\s]+/u', (string) $data['recipients']) ?: []),
            static fn (string $nom): bool => $nom !== '',
        ));
        $resolus = $this->messages->resolveRecipients($noms);

        if ($resolus['unknown'] !== []) {
            throw new HttpException(422, 'Pseudo introuvable : ' . implode(', ', $resolus['unknown']) . '.');
        }

        $this->assertNotFlooding($userId);
        $id = $this->messages->start($userId, $resolus['ids'], (string) ($data['subject'] ?? ''), (string) $data['content']);
        $this->limiter->hit('messages:' . $userId, MessageController::SEND_WINDOW);

        return new JsonResponse(['id' => $id]);
    }

    /**
     * @param array<string, mixed> $liste
     * @return array<string, mixed>
     */
    private function listing(array $liste): array
    {
        return [
            'items' => array_map($this->present->conversation(...), array_values($liste['items'] ?? [])),
            'page' => (int) ($liste['page'] ?? 1),
            'pages' => (int) ($liste['pages'] ?? 1),
        ];
    }

    private function assertNotFlooding(int $userId): void
    {
        if ($this->limiter->tooManyAttempts('messages:' . $userId, MessageController::SEND_MAX)) {
            throw new HttpException(429, 'Trop de messages récents. Réessayez dans quelques minutes.');
        }
    }
}
