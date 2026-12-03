<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Mobile;

use AtlasTorrent\Repositories\BadgeRepository;
use AtlasTorrent\Repositories\MobileCounterRepository;
use AtlasTorrent\Services\BadgeService;
use Throwable;

/**
 * Succès exclusifs à l'application mobile.
 *
 * Ce sont des badges ordinaires (affichés sur le profil du site), mais sans
 * règle automatique : seul ce service les décerne, et il n'est appelé que
 * depuis les routes de l'API mobile, après que le serveur a lui-même constaté
 * le fait (connexion réussie, réaction enregistrée, gain réel). L'application
 * ne peut pas réclamer un succès : aucune route ne le permet.
 *
 * Un succès ne doit jamais faire échouer l'action qui le mérite : toute
 * erreur est avalée, l'action principale a déjà eu lieu.
 */
final class MobileAchievementService
{
    public const FIRST_LOGIN = 'mobile_first_login';
    public const QR_LOGIN = 'mobile_qr_login';
    public const CHAT_REACTIONS = 'mobile_chat_reactions';
    public const WHEEL_FIRST = 'mobile_wheel_first';
    public const WHEEL_STREAK = 'mobile_wheel_streak';
    public const WHEEL_JACKPOT = 'mobile_wheel_jackpot';
    public const SECOND_CHANCE = 'mobile_second_chance';

    /** Paliers des succès à compteur. */
    public const CHAT_REACTIONS_GOAL = 10;
    public const WHEEL_STREAK_GOAL = 7;

    /** Préfixe commun : sert à reconnaître ces badges dans le catalogue. */
    public const PREFIX = 'mobile_';

    public function __construct(
        private readonly BadgeService $badges,
        private readonly BadgeRepository $repository,
        private readonly MobileCounterRepository $counters,
    ) {
    }

    /**
     * Décerne un succès. Retourne son nom s'il vient d'être obtenu.
     */
    public function unlock(int $userId, string $slug): ?string
    {
        try {
            if (!$this->badges->grant($userId, $slug)) {
                return null;
            }

            return (string) ($this->repository->findBySlug($slug)['name'] ?? '');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Compte une réaction posée dans le chat depuis l'application.
     */
    public function chatReaction(int $userId): ?string
    {
        try {
            $total = $this->counters->increment($userId, 'chat_reactions');
        } catch (Throwable) {
            return null;
        }

        return $total >= self::CHAT_REACTIONS_GOAL ? $this->unlock($userId, self::CHAT_REACTIONS) : null;
    }

    /**
     * Catalogue des succès de l'application, avec l'état du membre.
     *
     * @return list<array{slug: string, name: string, description: string, color: string, owned: bool, awarded_at: string|null}>
     */
    public function catalog(int $userId): array
    {
        $liste = [];

        foreach ($this->badges->catalog($userId) as $badge) {
            if (!str_starts_with((string) $badge['slug'], self::PREFIX)) {
                continue;
            }

            $liste[] = [
                'slug' => (string) $badge['slug'],
                'name' => (string) $badge['name'],
                'description' => (string) $badge['description'],
                'color' => (string) $badge['color'],
                'owned' => (bool) $badge['owned'],
                'awarded_at' => $badge['awarded_at'] !== null ? (string) $badge['awarded_at'] : null,
            ];
        }

        return $liste;
    }
}
