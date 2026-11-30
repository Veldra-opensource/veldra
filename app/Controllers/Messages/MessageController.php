<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Messages;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\HttpException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Security\RateLimiter;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Messages\MessageInboxService;
use AtlasTorrent\Services\Messages\MessageService;

/**
 * Messagerie privée : boîte de réception, lecture d'un fil, écriture.
 *
 * La composition des groupes relève de GroupController. Aucune suppression de
 * message n'est exposée : un message se corrige (MessageService::editMessage).
 */
final class MessageController extends Controller
{
    private const RULES_CONTENT = 'required|string|min:1|max:20000';
    private const RULES_SUBJECT = 'nullable|string|max:190';

    /** Fenêtre de limitation de l'envoi, en secondes. */
    private const SEND_WINDOW = 600;

    /** Nombre maximal d'envois par fenêtre et par compte. */
    private const SEND_MAX = 30;

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly MessageService $messages,
        private readonly MessageInboxService $inbox,
        private readonly RateLimiter $limiter,
    ) {
        parent::__construct($view, $session);
    }

    public function index(Request $request): Response
    {
        $query = trim((string) $request->string('q'));

        if ($query !== '') {
            return $this->render('messages.index', [
                'title' => 'Recherche : ' . $query,
                'active' => 'messages',
                'lists' => $this->inbox->inbox(
                    (int) $this->auth->id(),
                    $this->page($request, 'pd'),
                    $this->page($request, 'pg'),
                ),
                'archived' => false,
                'search' => $this->inbox->search((int) $this->auth->id(), $query),
            ]);
        }

        return $this->render('messages.index', [
            'title' => 'Messages',
            'active' => 'messages',
            'lists' => $this->inbox->inbox(
                (int) $this->auth->id(),
                $this->page($request, 'pd'),
                $this->page($request, 'pg'),
            ),
            'archived' => false,
        ]);
    }

    public function archived(Request $request): Response
    {
        return $this->render('messages.index', [
            'title' => 'Messages archivés',
            'active' => 'messages',
            'lists' => $this->inbox->archived(
                (int) $this->auth->id(),
                $this->page($request, 'pd'),
                $this->page($request, 'pg'),
            ),
            'archived' => true,
        ]);
    }

    public function create(Request $request): Response
    {
        // Destinataire proposé par l'URL : « Envoyer un message » depuis un
        // profil doit arriver avec le champ déjà rempli. Le pseudo n'est pas
        // vérifié ici — l'envoi le fera, et proposer un pseudo inexistant ne
        // coûte qu'une correction de saisie.
        $destinataire = trim((string) $request->query('destinataire', ''));

        return $this->render('messages.create', [
            'title' => 'Nouveau message',
            'active' => 'messages',
            'prefilledRecipient' => preg_match('/^[A-Za-z0-9_-]{3,32}$/', $destinataire) === 1
                ? $destinataire
                : '',
        ]);
    }

    public function store(Request $request): Response
    {
        $userId = (int) $this->auth->id();

        $data = $this->validate($request, [
            'recipients' => 'required|string|min:3|max:700',
            'subject' => self::RULES_SUBJECT,
            'content' => self::RULES_CONTENT,
        ], [
            'recipients.required' => 'Indiquez au moins un destinataire.',
        ]);

        $resolved = $this->messages->resolveRecipients(
            $this->splitRecipients((string) $data['recipients'])
        );

        if ($resolved['unknown'] !== []) {
            $this->flash('danger', sprintf(
                'Pseudo introuvable : %s.',
                implode(', ', $resolved['unknown']),
            ));

            return $this->redirect('/messages/nouveau');
        }

        $this->assertNotFlooding($userId);

        $conversationId = $this->messages->start(
            $userId,
            $resolved['ids'],
            (string) ($data['subject'] ?? ''),
            (string) $data['content'],
        );
        $this->limiter->hit('messages:' . $userId, self::SEND_WINDOW);

        $this->flash('success', count($resolved['ids']) > 1 ? 'Groupe créé.' : 'Message envoyé.');

        return $this->redirect('/messages/' . $conversationId);
    }

    public function show(Request $request): Response
    {
        $thread = $this->inbox->thread(
            (int) $request->route('id'),
            (int) $this->auth->id(),
            $this->page($request, 'page'),
        );

        return $this->render('messages.show', [
            'title' => $this->inbox->title($thread['conversation'], $thread['members']),
            'active' => 'messages',
            'thread' => $thread,
            'editing' => $request->integer('modifier'),
        ]);
    }

    public function reply(Request $request): Response
    {
        $conversationId = (int) $request->route('id');
        $userId = (int) $this->auth->id();

        $data = $this->validate($request, ['content' => self::RULES_CONTENT]);
        $this->assertNotFlooding($userId);

        $messageId = $this->messages->reply($conversationId, $userId, (string) $data['content']);
        $this->limiter->hit('messages:' . $userId, self::SEND_WINDOW);

        $this->flash('success', 'Message envoyé.');

        return $this->redirect(sprintf(
            '/messages/%d?page=%d#message-%d',
            $conversationId,
            $this->inbox->pageCount($conversationId),
            $messageId,
        ));
    }

    /**
     * Corrige un message. Remplace la suppression, volontairement absente.
     */
    public function update(Request $request): Response
    {
        $conversationId = (int) $request->route('id');
        $messageId = (int) $request->route('messageId');

        $data = $this->validate($request, ['content' => self::RULES_CONTENT]);

        $this->messages->editMessage(
            $conversationId,
            $messageId,
            (int) $this->auth->id(),
            (string) $data['content'],
        );

        $this->flash('success', 'Message modifié.');

        return $this->redirect(sprintf('/messages/%d#message-%d', $conversationId, $messageId));
    }

    /**
     * Aperçu Markdown côté serveur (SECURITY.md : aucun rendu navigateur).
     */
    public function preview(Request $request): Response
    {
        $data = $this->validate($request, ['content' => self::RULES_CONTENT]);

        return $this->json(['html' => $this->messages->preview((string) $data['content'])]);
    }

    /**
     * Découpe une saisie de destinataires séparés par virgule, point-virgule
     * ou espace — l'utilisateur ne doit pas avoir à deviner le séparateur.
     *
     * @return array<int, string>
     */
    private function splitRecipients(string $raw): array
    {
        return array_values(array_filter(
            array_map(trim(...), preg_split('/[,;\s]+/u', $raw) ?: []),
            static fn (string $name): bool => $name !== '',
        ));
    }

    private function assertNotFlooding(int $userId): void
    {
        if ($this->limiter->tooManyAttempts('messages:' . $userId, self::SEND_MAX)) {
            throw new HttpException(429, 'Trop de messages récents. Réessayez dans quelques minutes.');
        }
    }

    private function page(Request $request, string $parameter): int
    {
        return max(1, $request->integer($parameter, 1) ?? 1);
    }
}
