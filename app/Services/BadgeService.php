<?php

declare(strict_types=1);

namespace AtlasTorrent\Services;

use AtlasTorrent\Models\User;
use AtlasTorrent\Repositories\AchievementRepository;
use AtlasTorrent\Repositories\BadgeRepository;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\ForumPostRepository;
use AtlasTorrent\Repositories\UserRepository;

/**
 * Attribution des badges.
 *
 * Les critères sont décrits en base, pas dans le code : ce service se contente
 * de mesurer la valeur correspondante et de comparer au palier. Ajouter un
 * badge ne demande donc aucun déploiement.
 *
 * L'évaluation est idempotente : elle peut être rejouée à volonté, l'unicité en
 * base empêchant tout doublon. Un badge obtenu n'est jamais retiré — il
 * récompense un fait passé, que la suite ne défait pas.
 */
final class BadgeService
{
    public function __construct(
        private readonly BadgeRepository $badges,
        private readonly UserRepository $users,
        private readonly ForumPostRepository $posts,
        private readonly NotificationService $notifier,
        // Optionnels et derniers : les jeux de tests qui construisent ce
        // service par arguments positionnels ne doivent pas être cassés par la
        // récompense en points, arrivée après eux.
        private readonly ?AchievementRepository $mesures = null,
        private readonly ?BonusRepository $bonus = null,
        private readonly ?BonusService $points = null,
    ) {
    }

    /**
     * Évalue tous les critères pour un membre et attribue ce qui est acquis.
     *
     * @return array<int, string> Noms des badges obtenus à cette évaluation.
     */
    public function evaluate(int $userId): array
    {
        $user = $this->users->findById($userId);

        if ($user === null) {
            return [];
        }

        $owned = $this->badges->ownedIds($userId);
        $obtenus = [];

        foreach ($this->badges->automatic() as $badge) {
            if (in_array((int) $badge['id'], $owned, true)) {
                continue;
            }

            $valeur = $this->measure((string) $badge['rule'], $user);

            if ($valeur === null || $valeur < (int) $badge['threshold']) {
                continue;
            }

            if ($this->deliver($userId, $badge)) {
                $obtenus[] = (string) $badge['name'];
            }
        }

        return $obtenus;
    }

    /**
     * Décerne un badge sans règle automatique, désigné par son identifiant.
     *
     * Pour les badges que seul un événement précis peut mériter (succès de
     * l'application mobile) : l'appelant a constaté le fait, ce service
     * l'enregistre avec la même prime et la même notification qu'un autre.
     *
     * @return bool Vrai si le badge vient d'être obtenu, faux s'il l'était déjà.
     */
    public function grant(int $userId, string $slug): bool
    {
        $badge = $this->badges->findBySlug($slug);

        return $badge !== null && $this->deliver($userId, $badge);
    }

    /**
     * Badges d'un membre, pour son profil.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(int $userId): array
    {
        return $this->badges->forUser($userId);
    }

    /**
     * Catalogue complet avec l'état d'obtention du membre.
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalog(int $userId): array
    {
        // « Obtenu » se déduit de la date : une seule source, donc pas de badge
        // marqué acquis sans date, ni l'inverse.
        return array_map(
            static fn (array $badge): array => $badge + ['owned' => $badge['awarded_at'] !== null],
            $this->badges->catalog($userId),
        );
    }

    /**
     * Enregistre l'obtention, verse la prime et prévient le membre.
     *
     * @param array<string, mixed> $badge
     */
    private function deliver(int $userId, array $badge): bool
    {
        if (!$this->badges->award($userId, (int) $badge['id'])) {
            return false;
        }

        $prime = $this->reward($userId, (int) $badge['id'], (int) ($badge['reward_points'] ?? 0));

        $this->notifier->notify(
            $userId,
            'badge',
            $prime > 0
                ? sprintf('Badge obtenu : %s (+%d points)', (string) $badge['name'], $prime)
                : sprintf('Badge obtenu : %s', (string) $badge['name']),
            '/profil',
            subjectType: 'badge',
            subjectId: (int) $badge['id'],
        );

        return true;
    }

    /**
     * Verse la prime attachée au badge.
     *
     * Le mouvement porte le badge comme sujet : la clé d'unicité du registre
     * interdit alors de le payer deux fois, quand bien même l'évaluation serait
     * rejouée — ce qu'elle est, à chaque synchronisation des compteurs.
     */
    private function reward(int $userId, int $badgeId, int $prime): int
    {
        if ($prime <= 0 || $this->bonus === null || $this->points === null) {
            return 0;
        }

        $verse = $this->bonus->record(
            $userId,
            (float) $prime,
            BonusService::REASON_BADGE,
            BonusService::SUBJECT_BADGE,
            $badgeId,
        );

        if (!$verse) {
            return 0;
        }

        $this->points->refresh($userId);

        return $prime;
    }

    /**
     * Valeur mesurée pour un critère.
     *
     * Retourne null si le critère est inconnu : un badge mal configuré ne doit
     * jamais être attribué par défaut.
     */
    private function measure(string $rule, User $user): ?int
    {
        return match ($rule) {
            'reputation' => $user->reputation,
            'seniority_days' => $user->seniorityDays(),
            'seedtime_hours' => intdiv($user->seedtimeSeconds, 3600),
            'forum_posts' => $this->posts->countByAuthor($user->id),

            // Le ratio est comparé en centièmes : les paliers de la base sont
            // des entiers, et « 1,5 » ne s'y écrirait pas.
            // Sur l'upload réel : le buffer offert à l'inscription vaut déjà
            // un ratio de 5 et ne doit pas distribuer les badges de ratio.
            'ratio_percent' => max(0, (int) round(User::ratioOf($user->uploaded, $user->downloaded) * 100)),
            'upload_gb' => intdiv($user->effectiveUpload(), 1024 ** 3),
            'level' => $user->level,

            'torrents_published' => $this->mesures?->publishedTorrents($user->id),
            'published_gb' => $this->mesures?->publishedGigabytes($user->id),
            'downloads_received' => $this->mesures?->downloadsOnOwnTorrents($user->id),
            'forum_topics' => $this->mesures?->forumTopics($user->id),
            'forum_solutions' => $this->mesures?->forumSolutions($user->id),
            'torrent_comments' => $this->mesures?->torrentComments($user->id),
            'invites_used' => $this->mesures?->invitesUsed($user->id),
            'bonus_earned' => $this->mesures?->bonusEarned($user->id),
            'hit_and_runs_cleared' => $this->mesures?->hitAndRunsCleared($user->id),
            'favorites' => $this->mesures?->favorites($user->id),
            'reactions_received' => $this->mesures?->reactionsReceived($user->id),

            default => null,
        };
    }
}
