<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Repositories\BadgeRepository;
use AtlasTorrent\Repositories\BonusRepository;
use AtlasTorrent\Repositories\DonationRepository;
use AtlasTorrent\Repositories\SettingRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\BonusService;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\TrackerSyncService;

/**
 * Attribution de l'avantage d'une offre de don.
 *
 * Point d'entrée unique, appelé aussi bien par le webhook Stripe (carte) que
 * par la validation du staff (crypto, virement) : un seul endroit décide
 * comment chaque type d'avantage se traduit, pour que les deux parcours ne
 * divergent jamais.
 *
 * Volontairement absent de la liste : aucune offre ne lève une sanction. La
 * boutique vend la même monnaie que la boutique à points (ShopService) — pas
 * de protection contre les règles (ANTI_ABUSE.md).
 */
final class DonationRewardService
{
    public const REASON_DONATION = 'donation';

    /**
     * Paliers de donateur, du plus élevé au plus bas : le premier atteint
     * gagne. L'ordre décroissant évite d'attribuer trois badges d'un coup à
     * qui franchit directement le palier le plus haut.
     *
     * @var array<int, array{slug: string, setting: string}>
     */
    private const TIERS = [
        ['slug' => 'donor_gold', 'setting' => 'donation.tier_gold_cents'],
        ['slug' => 'donor_silver', 'setting' => 'donation.tier_silver_cents'],
        ['slug' => 'donor_bronze', 'setting' => 'donation.tier_bronze_cents'],
    ];

    public function __construct(
        private readonly BonusRepository $ledger,
        private readonly BonusService $bonus,
        private readonly UserRepository $users,
        private readonly TrackerSyncService $tracker,
        private readonly BadgeRepository $badges,
        private readonly NotificationService $notifications,
        private readonly DonationRepository $donations,
        private readonly SettingRepository $settings,
    ) {
    }

    /**
     * @param array<string, mixed> $offer
     */
    public function apply(array $offer, int $userId, int $donationId): void
    {
        $type = (string) ($offer['reward_type'] ?? 'none');
        $value = (int) ($offer['reward_value'] ?? 0);

        match ($type) {
            'bonus_points' => $this->applyBonusPoints($userId, $value, $donationId),
            'freeleech_days' => $this->applyFreeleech($userId, $value),
            'invite' => $this->applyInvite($userId, $value),
            'badge' => $this->applyBadge($userId, $value),
            'hr_immunity_days' => $this->applyHrImmunity($userId, $value),
            'hr_and_freeleech' => $this->applyHrAndFreeleech($userId, $value),
            default => null,
        };

        // Le palier se calcule après coup, sur le cumul réel : il ne dépend
        // pas de l'offre choisie, mais de tout ce que le membre a donné.
        $palier = $this->awardTierBadge($userId);

        $this->notifications->notify(
            $userId,
            'donation.completed',
            'Merci pour votre don ! ' . $this->rewardSummary($type, $value)
                . ($palier !== null ? ' Vous obtenez le badge « ' . $palier .' ».' : ''),
            '/donation',
            null,
            'donation',
            $donationId,
        );
    }

    /**
     * Décerne le badge du palier atteint, s'il est nouveau.
     *
     * Appelé une fois le don marqué `completed` : le cumul lu ici inclut donc
     * déjà le don qui vient d'être validé.
     *
     * @return string|null Nom du badge fraîchement obtenu, null si aucun.
     */
    private function awardTierBadge(int $userId): ?string
    {
        $cumul = $this->donations->lifetimeTotalFor($userId);

        foreach (self::TIERS as $palier) {
            $seuil = $this->settings->integer($palier['setting'], 0);

            if ($seuil <= 0 || $cumul < $seuil) {
                continue;
            }

            $badge = $this->badges->findBySlug($palier['slug']);

            if ($badge === null) {
                return null;
            }

            // `award()` est idempotent : un membre déjà au palier ne reçoit
            // rien de neuf, et la notification ne l'annonce pas deux fois.
            return $this->badges->award($userId, (int) $badge['id'])
                ? (string) $badge['name']
                : null;
        }

        return null;
    }

    private function applyBonusPoints(int $userId, int $points, int $donationId): void
    {
        if ($points <= 0) {
            return;
        }

        $this->ledger->record($userId, (float) $points, self::REASON_DONATION, 'donation', $donationId);
        $this->bonus->refresh($userId);
    }

    private function applyFreeleech(int $userId, int $days): void
    {
        if ($days <= 0) {
            return;
        }

        $fin = $this->users->extendFreeleech($userId, $days * 86400);

        // Le tracker décide seul à chaque annonce : sans cette poussée,
        // l'avantage serait payé sur le site et sans effet sur le ratio.
        $this->tracker->syncPersonalFreeleech($userId, $fin);
    }

    private function applyInvite(int $userId, int $count): void
    {
        if ($count <= 0) {
            return;
        }

        $this->users->creditInvites($userId, $count);
    }

    private function applyBadge(int $userId, int $badgeId): void
    {
        if ($badgeId <= 0) {
            return;
        }

        $this->badges->award($userId, $badgeId);
    }

    private function applyHrImmunity(int $userId, int $days): void
    {
        if ($days <= 0) {
            return;
        }

        $this->users->extendHrImmunity($userId, $days * 86400);
    }

    private function applyHrAndFreeleech(int $userId, int $days): void
    {
        if ($days <= 0) {
            return;
        }

        // Apply both H&R immunity and freeleech for the same number of days
        $this->users->extendHrImmunity($userId, $days * 86400);
        $this->users->extendFreeleech($userId, $days * 86400);
    }

    private function rewardSummary(string $type, int $value): string
    {
        return match ($type) {
            'bonus_points' => sprintf('%d points bonus crédités.', $value),
            'freeleech_days' => sprintf('%d jour(s) de freeleech personnel activé(s).', $value),
            'invite' => sprintf('%d invitation(s) créditée(s).', $value),
            'badge' => 'Un badge a été ajouté à votre profil.',
            'hr_immunity_days' => sprintf('%d jour(s) de protection Hit & Run actif(s).', $value),
            'hr_and_freeleech' => sprintf('%d jour(s) de protection Hit & Run + freeleech.', $value),
            default => 'Votre soutien compte, sans contrepartie.',
        };
    }
}
