<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Repositories\DonationOfferRepository;
use AtlasTorrent\Repositories\DonationRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * File d'attente des dons crypto/virement : un membre du staff vérifie la
 * preuve fournie par le membre, puis valide ou rejette.
 *
 * Aucune décision automatique — c'est tout l'intérêt de ces deux moyens par
 * rapport à la carte : ils exigent un humain, faute de confirmation
 * technique tierce (ANTI_ABUSE.md, esprit général).
 */
final class DonationStaffService
{
    public function __construct(
        private readonly DonationRepository $donations,
        private readonly DonationOfferRepository $offers,
        private readonly DonationRewardService $rewards,
        private readonly ModerationLogService $log,
        private readonly NotificationService $notifications,
    ) {
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, total: int, pages: int}
     */
    public function queue(int $page, int $perPage): array
    {
        $total = $this->donations->countPendingManual();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));

        return [
            'items' => $this->donations->pendingManual($perPage, ($page - 1) * $perPage),
            'total' => $total,
            'pages' => $pages,
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function validate(int $donationId, int $staffId): array
    {
        $donation = $this->donations->find($donationId);

        if ($donation === null) {
            return ['ok' => false, 'message' => 'Don introuvable.'];
        }

        if (!$this->donations->markValidated($donationId, $staffId)) {
            return ['ok' => false, 'message' => 'Ce don a déjà été traité.'];
        }

        $offerId = $donation['offer_id'] !== null ? (int) $donation['offer_id'] : null;
        $offer = $offerId !== null ? $this->offers->find($offerId) : null;

        if ($offer !== null) {
            $this->rewards->apply($offer, (int) $donation['user_id'], $donationId);
        }

        $this->log->record(
            $staffId,
            'donation.validated',
            'donation',
            $donationId,
            sprintf('Don de %s validé', $this->montant($donation)),
        );

        return ['ok' => true, 'message' => 'Don validé, avantage accordé au membre.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function reject(int $donationId, int $staffId, string $reason): array
    {
        $donation = $this->donations->find($donationId);

        if ($donation === null) {
            return ['ok' => false, 'message' => 'Don introuvable.'];
        }

        if (!$this->donations->markRejected($donationId, $staffId, $reason)) {
            return ['ok' => false, 'message' => 'Ce don a déjà été traité.'];
        }

        $this->notifications->notify(
            (int) $donation['user_id'],
            'donation.rejected',
            'Votre don n’a pas pu être validé' . ($reason !== '' ? ' : ' . $reason : '.'),
            '/donation',
            $staffId,
            'donation',
            $donationId,
        );

        $this->log->record(
            $staffId,
            'donation.rejected',
            'donation',
            $donationId,
            sprintf('Don de %s rejeté : %s', $this->montant($donation), $reason),
        );

        return ['ok' => true, 'message' => 'Don rejeté, le membre est notifié.'];
    }

    /**
     * @param array<string, mixed> $donation
     */
    private function montant(array $donation): string
    {
        return number_format(((int) $donation['amount_cents']) / 100, 2, ',', ' ') . ' ' . (string) $donation['currency'];
    }
}
