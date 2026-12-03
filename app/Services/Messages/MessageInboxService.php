<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Messages;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Text\Markdown;
use AtlasTorrent\Repositories\MessageMemberRepository;
use AtlasTorrent\Repositories\MessageRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Lecture de la messagerie : boîte de réception et fils de discussion.
 *
 * Séparée de l'écriture (MessageService) : afficher une conversation et en
 * modifier le contenu sont deux responsabilités distinctes, et les regrouper
 * produisait une classe trop grosse pour rester lisible.
 *
 * Consulter un fil vaut lecture : le pointeur du membre est avancé ici.
 */
final class MessageInboxService
{
    public function __construct(
        private readonly Config $config,
        private readonly ConversationAccess $access,
        private readonly MessageMemberRepository $members,
        private readonly MessageRepository $messages,
        // Optionnel et dernier : les tests construisent ce service par
        // arguments positionnels.
        private readonly ?NotificationService $notifications = null,
    ) {
    }

    /**
     * Boîte de réception, séparée en échanges privés et groupes.
     *
     * Les deux listes sont paginées indépendamment : elles vivent côte à côte,
     * et tourner la page de l'une ne doit pas déplacer l'autre.
     *
     * @return array{direct: array<string, mixed>, group: array<string, mixed>}
     */
    public function inbox(int $userId, int $directPage, int $groupPage): array
    {
        return [
            'direct' => $this->conversationList($userId, $directPage, false, 'direct'),
            'group' => $this->conversationList($userId, $groupPage, false, 'group'),
        ];
    }

    /**
     * Conversations archivées, même séparation.
     *
     * @return array{direct: array<string, mixed>, group: array<string, mixed>}
     */
    public function archived(int $userId, int $directPage, int $groupPage): array
    {
        return [
            'direct' => $this->conversationList($userId, $directPage, true, 'direct'),
            'group' => $this->conversationList($userId, $groupPage, true, 'group'),
        ];
    }

    /** Total des messages non lus, pour le badge de la barre latérale. */
    public function unreadCount(int $userId): int
    {
        return $this->members->unreadCount($userId);
    }

    /**
     * Recherche dans les conversations du membre.
     *
     * Délègue à MessageRepository::search() qui garantit l'isolement : on ne
     * trouve un message que dans une conversation dont on est membre. Les
     * résultats sont décorés d'un aperçu et d'un rendu Markdown pour l'affichage.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, query: string}
     */
    public function search(int $userId, string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return ['items' => [], 'total' => 0, 'query' => ''];
        }

        $limit = max(1, (int) $this->config->get('site.pagination.messages', 25));
        $rows = $this->messages->search($userId, $query, $limit);
        $markdown = new Markdown();

        foreach ($rows as &$row) {
            $row['content_rendered'] = $markdown->render((string) $row['content']);
            $row['preview'] = $this->previewOf((string) $row['content']);
            $row['subject'] = (string) ($row['subject'] ?? '');
            $row['sender_name'] = (string) ($row['sender_name'] ?? '');
        }
        unset($row);

        return [
            'items' => $rows,
            'total' => count($rows),
            'query' => $query,
        ];
    }

    /**
     * Fil d'une conversation : messages, participants, état de lecture.
     *
     * Le site affiche le plus récent en haut (page 1 = derniers messages) ;
     * l'API mobile garde l'ordre chronologique attendu par l'application.
     *
     * @return array<string, mixed>
     */
    public function thread(int $conversationId, int $userId, int $page, bool $newestFirst = false): array
    {
        $conversation = $this->access->conversation($conversationId);
        $member = $this->access->member($conversationId, $userId);

        $perPage = $this->perPage();
        $total = $this->messages->countForConversation($conversationId);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        $items = $this->messages->paginate($conversationId, $perPage, ($page - 1) * $perPage, $newestFirst);
        $partners = $this->members->partners($conversationId, $userId);
        $isGroup = (string) ($conversation['type'] ?? 'direct') === 'group';

        $this->decorate($items, $userId, $partners, $isGroup);

        $latestId = $this->messages->latestId($conversationId);

        if ($latestId > 0) {
            $this->members->markRead($conversationId, $userId, $latestId);
        }

        // La conversation est lue : ses notifications aussi, et seulement elles.
        $this->notifications?->markSeen($userId, 'conversation', $conversationId);

        return [
            'conversation' => $conversation,
            'is_group' => $isGroup,
            'is_owner' => (string) ($member['role'] ?? 'member') === 'owner',
            'partner' => $partners[0] ?? ['user_id' => 0, 'username' => ''],
            'members' => $this->members->membersOf($conversationId),
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'perPage' => $perPage,
            'unread' => $this->members->unreadCountFor($conversationId, $userId),
            'is_archived' => $member['archived_at'] !== null,
        ];
    }

    /** Nombre de pages d'un fil, pour rejoindre la dernière après envoi. */
    public function pageCount(int $conversationId): int
    {
        return max(1, (int) ceil($this->messages->countForConversation($conversationId) / $this->perPage()));
    }

    /**
     * Titre affichable d'une conversation.
     *
     * @param array<string, mixed> $conversation
     * @param array<int, array<string, mixed>> $participants Membres hors soi.
     */
    public function title(array $conversation, array $participants = []): string
    {
        $subject = trim((string) ($conversation['subject'] ?? ''));

        if ($subject !== '') {
            return $subject;
        }

        $names = array_map(static fn (array $m): string => (string) $m['username'], $participants);

        if ($names === []) {
            return 'Conversation';
        }

        // Sans nom, un groupe s'identifie par ses participants — tronqués pour
        // que le titre reste lisible.
        return count($names) > 3
            ? implode(', ', array_slice($names, 0, 3)) . ' +' . (count($names) - 3)
            : implode(', ', $names);
    }

    /**
     * Enrichit les messages d'un fil pour l'affichage.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $partners
     */
    private function decorate(array &$items, int $userId, array $partners, bool $isGroup): void
    {
        // Accusé de lecture : sur un échange à deux, le pointeur du seul
        // correspondant suffit. Sur un groupe, un message n'est « vu » que
        // lorsque tous les autres l'ont lu — le plus petit pointeur fait foi.
        $readIds = array_map(
            static fn (array $partner): int => (int) ($partner['last_read_message_id'] ?? 0),
            $partners,
        );

        $readUpTo = $readIds === [] ? 0 : min($readIds);
        $readAt = $isGroup ? null : ($partners[0]['last_read_at'] ?? null);
        $markdown = new Markdown();

        foreach ($items as &$message) {
            $isSystem = (string) ($message['kind'] ?? 'user') === 'system';
            $isOwn = (int) $message['sender_id'] === $userId;

            $message['is_system'] = $isSystem;
            $message['is_own'] = $isOwn;
            $message['is_edited'] = ($message['edited_at'] ?? null) !== null;
            $message['can_edit'] = !$isSystem && $isOwn;
            $message['content_rendered'] = $isSystem
                ? ''
                : $markdown->render((string) $message['content']);
            $message['is_read'] = $isOwn && !$isSystem && (int) $message['id'] <= $readUpTo;
            $message['read_at'] = $message['is_read'] && (int) $message['id'] === $readUpTo
                ? $readAt
                : null;
        }
        unset($message);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, page: int, perPage: int, total: int, pages: int}
     */
    private function conversationList(int $userId, int $page, bool $archived, string $type): array
    {
        $perPage = $this->perPage();
        $total = $this->members->countForList($userId, $archived, $type);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        $items = $this->members->listFor($userId, $archived, $type, $perPage, ($page - 1) * $perPage);

        foreach ($items as &$row) {
            $row['subject'] = (string) ($row['subject'] ?? '');
            $row['preview'] = $this->previewOf((string) ($row['last_content'] ?? ''));
            $row['partner_names'] = (string) ($row['partner_names'] ?? '');
            $row['member_count'] = (int) ($row['member_count'] ?? 0);
        }
        unset($row);

        return [
            'items' => $items,
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ];
    }

    /**
     * Extrait un aperçu lisible d'un contenu Markdown.
     *
     * Les underscores ne sont retirés qu'en bordure de mot : à l'intérieur, ils
     * appartiennent au texte — un pseudo comme « forum_a_12 » deviendrait
     * « foruma12 » si on les supprimait tous.
     */
    private function previewOf(string $content): string
    {
        $content = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $content) ?? $content;
        $content = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $content) ?? $content;
        $content = preg_replace('/(\*\*|\*|~~|`)/', '', $content) ?? $content;
        $content = preg_replace('/(?<![\p{L}\p{N}])_+|_+(?![\p{L}\p{N}])/u', '', $content) ?? $content;
        $content = preg_replace('/^[#>\s]+/mu', '', $content) ?? $content;
        $content = preg_replace('/\s+/u', ' ', trim($content)) ?? $content;

        return mb_substr($content, 0, 140, 'UTF-8');
    }

    private function perPage(): int
    {
        return max(1, (int) $this->config->get('site.pagination.messages', 25));
    }
}
