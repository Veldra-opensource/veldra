<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\AchievementRepository;
use AtlasTorrent\Repositories\EventRepository;
use AtlasTorrent\Repositories\MessageMemberRepository;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\TorrentFavoriteRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\HitAndRunService;
use AtlasTorrent\Services\PreferenceService;
use AtlasTorrent\Services\TrackerClient;

/**
 * Assemble les données du tableau de bord.
 *
 * Le contrôleur ne calcule rien : il demande ici un jeu de données prêt à
 * afficher (ARCHITECTURE.md).
 *
 * Les chiffres proviennent tous du compte réel. Les modules encore absents —
 * activité de seed, torrents — ne sont pas simulés : ils remontent vides, et
 * la vue affiche un état explicite. Inventer des valeurs donnerait une fausse
 * impression de fonctionnement.
 */
final class DashboardService
{
    /** Nombre de suggestions affichées sur le tableau de bord. */
    private const SUGGESTIONS = 6;

    /** Paliers d'appréciation du ratio. */
    private const RATIO_BON = 1.0;
    private const RATIO_MOYEN = 0.4;

    public function __construct(
        private readonly RoleRepository $roles,
        private readonly NotificationService $notifications,
        private readonly BadgeService $badges,
        private readonly ProgressionService $progression,
        private readonly TorrentRepository $torrents,
        private readonly TorrentFavoriteRepository $favorites,
        private readonly TrackerClient $tracker,
        private readonly PreferenceService $preferences,
        // Optionnel et dernier : les jeux de tests qui construisent ce service
        // par arguments positionnels ne doivent pas être cassés par le H&R.
        private readonly ?HitAndRunService $hitAndRuns = null,
        // Modules ajoutés ensuite, toujours en fin de constructeur et toujours
        // optionnels : l'autowiring les fournit en production, les jeux de
        // tests positionnels restent valides.
        private readonly ?GoalService $goals = null,
        private readonly ?EventRepository $events = null,
        private readonly ?MessageMemberRepository $messages = null,
        private readonly ?AchievementRepository $achievements = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $role = $this->roles->find($user->primaryRoleId);

        return [
            'user' => $user,
            'role' => [
                'label' => (string) ($role['display_name'] ?? 'Membre'),
                'color' => isset($role['color']) ? (string) $role['color'] : null,
            ],
            'ratio' => $this->ratio($user, $this->achievements?->hasUnlimitedRatio($user->id) ?? false),
            'level' => $this->level($user),
            'seniority' => $this->seniority($user),
            'badges' => $this->badges->forUser($user->id),

            // Sessions réellement en cours, demandées au tracker. Ces trois
            // nombres étaient figés à zéro : le tableau de bord annonçait
            // « aucun transfert » à tout le monde, tous les jours, alors que le
            // tracker les connaissait depuis toujours.
            'activity' => $this->activity($user->id),

            // Obligations Hit & Run : un compteur discret, sans appel tracker —
            // le seed actuel se lit sur la page dédiée, pas sur le tableau de
            // bord. Le service peut être absent (jeux de tests).
            'hitAndRun' => $this->hitAndRuns === null
                ? null
                : $this->hitAndRuns->countsForUser($user->id),

            // Fil d'activité : les dernières notifications du compte.
            'notifications' => array_map(
                static fn (array $item): array => [
                    'id' => (int) $item['id'],
                    'text' => (string) $item['title'],
                    'url' => (string) $item['url'],
                    'time' => relative_time((string) $item['created_at']),
                    'read' => (int) $item['is_read'] === 1,
                ],
                $this->notifications->recent($user->id, 8),
            ),
            'torrents' => $this->recommendations($user->id),

            // Objectifs communautaires : les cibles actives avec la progression
            // du membre (GoalService ::forUser retourne items + atteints).
            'goals' => $this->goals === null ? ['items' => [], 'reached' => 0] : $this->goals->forUser($user),

            // Concours en cours, pour le tableau de bord : seuls les événements
            // réellement ouverts, avec leur date de fin.
            'events' => $this->events === null ? [] : $this->runningEvents(),

            // Derniers messages privés, sans appeler le service de messagerie
            // complet : la liste membre suffit et ne lève jamais de filtre.
            'messages' => $this->messages === null ? [] : $this->recentMessages($user->id),
        ];
    }

    /**
     * Concours actuellement ouverts, décorés pour l'affichage.
     *
     * @return list<array{id: int, title: string, ends_at: string, ends_in: string}>
     */
    private function runningEvents(): array
    {
        return array_map(static fn (array $event): array => [
            'id' => (int) $event['id'],
            'title' => (string) $event['title'],
            'ends_at' => (string) $event['ends_at'],
            'ends_in' => relative_time((string) $event['ends_at']),
        ], $this->events->running());
    }

    /**
     * Dernières conversations privées, décorées pour l'affichage.
     *
     * @return list<array{conversation_id: int, subject: string, last_content: ?string, unread: int, partners: string, url: string}>
     */
    private function recentMessages(int $userId): array
    {
        return array_map(static fn (array $row): array => [
            'conversation_id' => (int) $row['conversation_id'],
            'subject' => (string) $row['subject'],
            'last_content' => $row['last_content'] !== null ? (string) $row['last_content'] : null,
            'unread' => (int) $row['unread_count'],
            'partners' => (string) $row['partner_names'],
            'url' => '/messages/boite/' . (int) $row['conversation_id'],
        ], $this->messages->listFor($userId, false, 'direct', 5, 0));
    }

    /**
     * Ratio, sa lecture et sa représentation sur la jauge.
     *
     * @return array{value: float|null, display: string, state: string, label: string, gauge: int}
     */
    private function ratio(User $user, bool $unlimited = false): array
    {
        $value = $user->ratio();

        if ($unlimited) {
            return ['value' => $value, 'display' => '∞', 'state' => 'bon', 'label' => 'Ratio illimité', 'gauge' => 100];
        }

        if ($value === null) {
            // Rien échangé du tout : le ratio est mathématiquement indéfini,
            // mais un tiret au milieu d'une carte où tout le reste affiche zéro
            // se lit comme une panne. Le zéro est montré, et le ton reste
            // neutre : un compte qui vient d'ouvrir n'est pas un mauvais
            // partageur, il n'a simplement rien fait encore.
            return [
                'value' => null,
                'display' => '0,00',
                'state' => 'neutre',
                'label' => 'Aucun échange pour l’instant',
                'gauge' => 0,
            ];
        }

        [$state, $label] = match (true) {
            $value >= 2.0 => ['bon', 'Excellent'],
            $value >= self::RATIO_BON => ['bon', 'Bon'],
            $value >= self::RATIO_MOYEN => ['moyen', 'À surveiller'],
            default => ['faible', 'Insuffisant'],
        };

        return [
            'value' => $value,
            'display' => number_format($value, 2, ',', ' '),
            'state' => $state,
            'label' => $label,
            // La jauge sature à 2.0 : au-delà, l'arc n'apporterait plus
            // d'information et le chiffre suffit.
            'gauge' => (int) round(max(0.0, min($value / 2.0, 1.0)) * 100),
        ];
    }

    /**
     * Progression vers le niveau suivant.
     *
     * @return array{current: int, experience: int, needed: int, percent: int, remaining: int}
     */
    private function level(User $user): array
    {
        $needed = $this->progression->experienceForLevel($user->level + 1);
        $floor = $this->progression->experienceForLevel($user->level);
        $span = max(1, $needed - $floor);
        $earned = max(0, $user->experience - $floor);

        return [
            'current' => $user->level,
            'experience' => $user->experience,
            'needed' => $needed,
            'percent' => (int) round(min($earned / $span, 1.0) * 100),
            'remaining' => max(0, $needed - $user->experience),
        ];
    }

    /**
     * Ancienneté du compte.
     *
     * Le nombre de jours est borné à zéro : quelques secondes d'écart entre
     * l'horloge de la base et celle de PHP suffisent à rendre la différence
     * négative juste après l'inscription, et floor() la transformait alors en
     * « -1 jour ».
     *
     * @return array{since: string, days: int, label: string}
     */
    private function seniority(User $user): array
    {
        $created = strtotime($user->createdAt) ?: time();
        $days = $user->seniorityDays();

        return [
            'since' => $this->frenchMonth($created),
            'days' => $days,
            'label' => match (true) {
                $days === 0 => "Aujourd'hui",
                $days === 1 => '1 jour',
                default => $days . ' jours',
            },
        ];
    }

    /**
     * Mois et année en français.
     *
     * date('F') rend le mois en anglais quelle que soit la locale du serveur,
     * et setlocale() n'est pas fiable selon les locales installées.
     */
    private function frenchMonth(int $timestamp): string
    {
        $mois = [
            1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
            'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
        ];

        return $mois[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
    }

    /**
     * Ce que le membre partage en ce moment.
     *
     * @return array{seeding: int, leeching: int, active: int}
     */
    private function activity(int $userId): array
    {
        $activite = $this->tracker->userActivity($userId);

        return [
            'seeding' => $activite['seeding'],
            'leeching' => $activite['leeching'],
            'active' => $activite['seeding'] + $activite['leeching'],
        ];
    }

    /**
     * Suggestions de torrents, tirées des favoris du membre.
     *
     * La carte du tableau de bord attend une forme d'affichage, pas la ligne
     * du dépôt : la conversion se fait ici, la vue ne connaît pas le schéma.
     *
     * @return list<array{name: string, category: string, size: int, seeders: int, leechers: int, uploader: string, url: string}>
     */
    private function recommendations(int $userId): array
    {
        $lignes = $this->torrents->recommendedFor(
            $userId,
            $this->favorites->idsForUser($userId),
            self::SUGGESTIONS,
            $this->preferences->enabled($userId, 'display.hide_adult'),
        );

        return array_map(static fn (array $row): array => [
            'name' => (string) $row['title'],
            'category' => (string) ($row['category_name'] ?? 'Sans catégorie'),
            'size' => (int) ($row['size_bytes'] ?? 0),
            // Même règle que le catalogue : compteurs du site + compteurs des
            // trackers d'origine pour un torrent public.
            'seeders' => (int) ($row['seeders'] ?? 0) + (int) ($row['public_seeders'] ?? 0),
            'leechers' => (int) ($row['leechers'] ?? 0) + (int) ($row['public_leechers'] ?? 0),
            'uploader' => ($row['uploader_retired_at'] ?? null) !== null
                ? 'Uploader retiré'
                : (string) ($row['uploader_name'] ?? 'compte supprimé'),
            'url' => '/torrents/' . (int) $row['id'],
        ], array_values($lignes));
    }
}
