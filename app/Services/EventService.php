<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\EventRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Concours communautaires : classement et clôture.
 *
 * Les concours comptent des actions datées — publications, messages, points
 * bonus gagnés. Aucune métrique à historique temporel (temps de seed, volume
 * uploadé sur la période) : la Zero Log interdit de conserver ces séries, et
 * un concours mesuré sur un cumul serait toujours gagné d'avance par les
 * anciens comptes.
 *
 * La clôture crédite les prix par le registre bonus avec l'unicité
 * (user, "event", "event", événement) : rejouée par le cron ou le staff, elle
 * ne verse jamais deux fois.
 */
final class EventService
{
    /** Concours : nombre de torrents publiés sur la période. */
    public const TYPE_TORRENTS = 'torrents_published';

    /** Concours : nombre de messages de forum sur la période. */
    public const TYPE_FORUM_POSTS = 'forum_posts';

    /** Concours : nombre de commentaires de torrents sur la période. */
    public const TYPE_COMMENTS = 'comments';

    /** Concours : points bonus gagnés sur la période. */
    public const TYPE_BONUS = 'bonus_earned';

    /** Motif bonus d'une récompense de concours. */
    private const REASON_EVENT = 'event';

    /** Type d'objet bonus d'une récompense de concours. */
    private const SUBJECT_EVENT = 'event';

    /**
     * @var array<string, array{label: string, description: string}>
     */
    public const TYPES = [
        self::TYPE_TORRENTS => [
            'label' => 'Publications',
            'description' => 'Le membre qui publie le plus de torrents entre les deux dates.',
        ],
        self::TYPE_FORUM_POSTS => [
            'label' => 'Messages de forum',
            'description' => 'Le membre le plus actif sur le forum entre les deux dates.',
        ],
        self::TYPE_COMMENTS => [
            'label' => 'Commentaires',
            'description' => 'Le membre qui écrit le plus de commentaires de torrents entre les deux dates.',
        ],
        self::TYPE_BONUS => [
            'label' => 'Points bonus gagnés',
            'description' => 'Le membre qui gagne le plus de points bonus (seed, rareté, badges) entre les deux dates.',
        ],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly EventRepository $events,
        private readonly BonusRepository $bonus,
        private readonly BonusService $bonusService,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * Statut calculé d'un événement : "upcoming", "running", "finished",
     * "cancelled" ou "passed" (terminé, récompenses pas encore versées).
     *
     * @param array<string, mixed> $event
     */
    public function stateOf(array $event): string
    {
        if ($event['status'] === EventRepository::STATUS_CANCELLED) {
            return 'cancelled';
        }

        $now = time();
        $debut = strtotime((string) $event['starts_at']) ?: $now;
        $fin = strtotime((string) $event['ends_at']) ?: $now;

        if ($event['status'] === EventRepository::STATUS_ENDED) {
            return 'finished';
        }

        if ($now < $debut) {
            return 'upcoming';
        }

        if ($now <= $fin) {
            return 'running';
        }

        return 'passed';
    }

    /**
     * Classement d'un événement, du premier au dernier.
     *
     * @return list<array{rank: int, user_id: int, username: string, avatar: ?string, value: float, display: string}>
     */
    public function ranking(int $eventId, int $limit = 50): array
    {
        $event = $this->events->find($eventId);

        if ($event === null) {
            return [];
        }

        $rows = $this->rankingQuery((string) $event['type'], (string) $event['starts_at'], (string) $event['ends_at'], $limit);

        $items = [];

        foreach ($rows as $index => $row) {
            $value = (float) ($row['value'] ?? 0);

            if ($value <= 0) {
                continue;
            }

            $items[] = [
                'rank' => $index + 1,
                'user_id' => (int) $row['user_id'],
                'username' => (string) $row['username'],
                'avatar' => $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null,
                'value' => $value,
                'display' => $this->displayValue((string) $event['type'], $value),
            ];
        }

        return $items;
    }

    /**
     * Clôture un concours : calcule les prix et crédite les points bonus.
     *
     * Idempotente : si les récompenses ont déjà été versées (rewarded_at
     * posé), elle ne fait rien. Le registre bonus ajoute sa propre garde par
     * unicité (INSERT IGNORE), même si la marque venait à manquer.
     *
     * @return int Nombre de comptes crédités (0 si déjà clôturé).
     */
    public function close(int $eventId): int
    {
        return $this->connection->transaction(function () use ($eventId): int {
            $event = $this->events->find($eventId);

            if ($event === null
                || $event['status'] === EventRepository::STATUS_ENDED
                || $event['rewarded_at'] !== null) {
                return 0;
            }

            $prizes = [
                1 => (float) ($event['prize_first'] ?? 0),
                2 => (float) ($event['prize_second'] ?? 0),
                3 => (float) ($event['prize_third'] ?? 0),
            ];

            if ($prizes[1] <= 0 && $prizes[2] <= 0 && $prizes[3] <= 0) {
                // Aucun prix configuré : la clôture marque simplement la fin.
                $this->events->markEnded($eventId, date('Y-m-d H:i:s'));

                return 0;
            }

            $ranking = $this->ranking($eventId, 3);
            $credited = 0;

            foreach ($ranking as $index => $row) {
                $prize = $prizes[$index + 1] ?? 0.0;

                if ($prize <= 0) {
                    continue;
                }

                $userId = (int) $row['user_id'];

                // INSERT IGNORE : ne double jamais le versement.
                if (!$this->bonus->record($userId, $prize, self::REASON_EVENT, self::SUBJECT_EVENT, $eventId)) {
                    continue;
                }

                $this->bonusService->refresh($userId);

                $this->notifications->notify(
                    $userId,
                    'bonus.received',
                    sprintf(
                        'Vous terminez %dᵉ du concours « %s » : %s points bonus.',
                        $row['rank'],
                        (string) $event['title'],
                        number_format($prize, 2, ',', ' '),
                    ),
                    '/evenements',
                );

                ++$credited;
            }

            $this->events->markEnded($eventId, date('Y-m-d H:i:s'));

            return $credited;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rankingQuery(string $type, string $startsAt, string $endsAt, int $limit): array
    {
        return match ($type) {
            self::TYPE_TORRENTS => $this->events->topUploaders($startsAt, $endsAt, $limit),
            self::TYPE_FORUM_POSTS => $this->events->topForumPosters($startsAt, $endsAt, $limit),
            self::TYPE_COMMENTS => $this->events->topCommenters($startsAt, $endsAt, $limit),
            self::TYPE_BONUS => $this->events->topBonusEarners($startsAt, $endsAt, $limit),
            default => [],
        };
    }

    /**
     * Lecture d'une valeur selon le type de concours.
     */
    private function displayValue(string $type, float $value): string
    {
        return $type === self::TYPE_BONUS
            ? number_format($value, 2, ',', ' ') . ' pts'
            : number_format($value, 0, ',', ' ');
    }
}
