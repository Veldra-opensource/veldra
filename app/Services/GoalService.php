<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\GoalRepository;

/**
 * Progression des objectifs du tableau de bord.
 *
 * Les objectifs sont définis par le staff (table `goals`) ; ce service calcule
 * la valeur courante de chaque métrique pour un membre et sa progression vers
 * la cible. Aucune donnée d'historique n'est consultée : les métriques
 * comptées par date (publications, messages, commentaires) filtrent
 * `created_at`, les autres lisent les compteurs agrégés du compte.
 */
final class GoalService
{
    /** Métrique : volume uploadé (cible en Go, cumul depuis toujours). */
    public const METRIC_UPLOAD = 'upload';

    /** Métrique : volume téléchargé (cible en Go, cumul depuis toujours). */
    public const METRIC_DOWNLOAD = 'download';

    /** Métrique : temps de seed (cible en heures, cumul depuis toujours). */
    public const METRIC_SEEDTIME = 'seedtime';

    /** Métrique : ratio de partage (cible en multiples, depuis toujours). */
    public const METRIC_RATIO = 'ratio';

    /** Métrique : niveau du compte (depuis toujours). */
    public const METRIC_LEVEL = 'level';

    /** Métrique : expérience accumulée (depuis toujours). */
    public const METRIC_EXPERIENCE = 'experience';

    /** Métrique : points bonus au solde (depuis toujours). */
    public const METRIC_BONUS = 'bonus';

    /** Métrique : torrents publiés (comptage par date). */
    public const METRIC_TORRENTS = 'torrents';

    /** Métrique : messages de forum écrits (comptage par date). */
    public const METRIC_FORUM_POSTS = 'forum_posts';

    /** Métrique : commentaires de torrents écrits (comptage par date). */
    public const METRIC_COMMENTS = 'comments';

    /** Période : depuis toujours (seule possible pour les compteurs agrégés). */
    public const PERIOD_EVER = 'ever';

    /** Période : mois civil en cours. */
    public const PERIOD_MONTH = 'month';

    /** Période : semaine en cours (du lundi au dimanche). */
    public const PERIOD_WEEK = 'week';

    /** Métriques qui se comptent sur une fenêtre de dates. */
    private const DATE_METRICS = [
        self::METRIC_TORRENTS,
        self::METRIC_FORUM_POSTS,
        self::METRIC_COMMENTS,
    ];

    /**
     * @var array<string, string>
     */
    public const METRICS = [
        self::METRIC_UPLOAD => 'Volume uploadé (Go, cumul)',
        self::METRIC_DOWNLOAD => 'Volume téléchargé (Go, cumul)',
        self::METRIC_SEEDTIME => 'Temps de seed (heures, cumul)',
        self::METRIC_RATIO => 'Ratio de partage',
        self::METRIC_LEVEL => 'Niveau du compte',
        self::METRIC_EXPERIENCE => 'Expérience accumulée',
        self::METRIC_BONUS => 'Points bonus au solde',
        self::METRIC_TORRENTS => 'Torrents publiés',
        self::METRIC_FORUM_POSTS => 'Messages de forum',
        self::METRIC_COMMENTS => 'Commentaires de torrents',
    ];

    /**
     * @var array<string, string>
     */
    public const PERIODS = [
        self::PERIOD_EVER => 'Depuis toujours',
        self::PERIOD_MONTH => 'Mois en cours',
        self::PERIOD_WEEK => 'Semaine en cours',
    ];

    public function __construct(
        private readonly GoalRepository $goals,
    ) {
    }

    /**
     * Objectifs actifs avec la progression du membre.
     *
     * @return array{items: list<array<string, mixed>>, reached: int}
     */
    public function forUser(User $user): array
    {
        $items = [];
        $reached = 0;

        foreach ($this->goals->active() as $goal) {
            $metric = (string) $goal['metric'];
            $target = (float) $goal['target'];

            if (!isset(self::METRICS[$metric]) || $target <= 0) {
                continue;
            }

            $current = $this->currentFor($user, $goal);
            $percent = (int) round(min($current / $target, 1.0) * 100);

            if ($percent >= 100) {
                ++$reached;
            }

            $items[] = [
                'id' => (int) $goal['id'],
                'title' => (string) $goal['title'],
                'description' => $goal['description'] !== null ? (string) $goal['description'] : null,
                'metric' => $metric,
                'current' => $current,
                'target' => $target,
                'percent' => $percent,
                'reached' => $percent >= 100,
                'display' => $this->display($metric, $current),
                'target_display' => $this->display($metric, $target),
            ];
        }

        return ['items' => $items, 'reached' => $reached];
    }

    /**
     * La période de début d'une fenêtre « mois » ou « semaine ».
     */
    public function periodSince(string $period): ?string
    {
        return match ($period) {
            self::PERIOD_MONTH => date('Y-m-01 00:00:00'),
            self::PERIOD_WEEK => date('Y-m-d 00:00:00', strtotime('monday this week')),
            default => null,
        };
    }

    /**
     * Valeur courante d'une métrique pour un membre et un objectif.
     */
    public function currentFor(User $user, array $goal): float
    {
        $metric = (string) $goal['metric'];
        $period = (string) $goal['period'];
        $since = $this->periodSince($period);

        return match ($metric) {
            self::METRIC_UPLOAD => $user->effectiveUpload() / 1073741824,
            self::METRIC_DOWNLOAD => $user->downloaded / 1073741824,
            self::METRIC_SEEDTIME => $user->seedtimeSeconds / 3600,
            self::METRIC_RATIO => $user->ratio() ?? 0.0,
            self::METRIC_LEVEL => (float) $user->level,
            self::METRIC_EXPERIENCE => (float) $user->experience,
            self::METRIC_BONUS => $user->bonusPoints,
            self::METRIC_TORRENTS => (float) $this->goals->countActivitySince(
                'torrents',
                'uploader_id',
                $user->id,
                $since,
            ),
            self::METRIC_FORUM_POSTS => (float) $this->goals->countActivitySince(
                'forum_posts',
                'author_id',
                $user->id,
                $since,
            ),
            self::METRIC_COMMENTS => (float) $this->goals->countActivitySince(
                'torrent_comments',
                'user_id',
                $user->id,
                $since,
            ),
            default => 0.0,
        };
    }

    /**
     * Unité de lecture d'une métrique pour l'affichage.
     */
    public function display(string $metric, float $value): string
    {
        return match ($metric) {
            self::METRIC_UPLOAD, self::METRIC_DOWNLOAD => number_format($value, 2, ',', ' ') . ' Go',
            self::METRIC_SEEDTIME => number_format($value, 1, ',', ' ') . ' h',
            self::METRIC_RATIO => number_format($value, 2, ',', ' '),
            default => number_format($value, 0, ',', ' '),
        };
    }

    /**
     * Périodes autorisées pour une métrique.
     *
     * @return list<string>
     */
    public function allowedPeriods(string $metric): array
    {
        return in_array($metric, self::DATE_METRICS, true)
            ? [self::PERIOD_EVER, self::PERIOD_MONTH, self::PERIOD_WEEK]
            : [self::PERIOD_EVER];
    }

    /**
     * Une période est-elle valable pour cette métrique ?
     */
    public function isAllowedPeriod(string $metric, string $period): bool
    {
        return in_array($period, $this->allowedPeriods($metric), true);
    }
}
