<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Donation;

use AtlasTorrent\Core\Log\Logger;
use AtlasTorrent\Repositories\DonationOfferRepository;
use AtlasTorrent\Repositories\DonationRepository;

/**
 * Réception des événements Stripe.
 *
 * Le webhook est la seule source de vérité pour un paiement carte : jamais le
 * navigateur du membre, qui pourrait revenir sur la page de succès sans avoir
 * payé, ou ne jamais y revenir après un paiement pourtant réussi. La
 * signature est vérifiée avant toute lecture du contenu (StripeClient).
 */
final class DonationWebhookService
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly DonationRepository $donations,
        private readonly DonationOfferRepository $offers,
        private readonly DonationRewardService $rewards,
        private readonly Logger $logger,
    ) {
    }

    /**
     * @return bool true si l'événement a été traité (signature valide),
     *              indépendamment de son type — un webhook non pertinent est
     *              accepté sans effet, pas rejeté.
     */
    public function handle(string $payload, string $signatureHeader): bool
    {
        if (!$this->stripe->verifyWebhookSignature($payload, $signatureHeader)) {
            $this->logger->error('Webhook Stripe : signature invalide');

            return false;
        }

        try {
            /** @var array<string, mixed> $event */
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->logger->error('Webhook Stripe : charge utile illisible');

            return false;
        }

        if (($event['type'] ?? '') !== 'checkout.session.completed') {
            return true;
        }

        /** @var array<string, mixed> $session */
        $session = $event['data']['object'] ?? [];
        $donationId = (int) ($session['client_reference_id'] ?? 0);
        $paid = ($session['payment_status'] ?? '') === 'paid';

        if ($donationId <= 0 || !$paid) {
            return true;
        }

        $donation = $this->donations->find($donationId);

        if ($donation === null) {
            return true;
        }

        // Idempotent : Stripe peut rejouer un webhook, l'avantage ne doit
        // être accordé qu'une fois.
        if (!$this->donations->markCompleted($donationId)) {
            return true;
        }

        $offerId = $donation['offer_id'] !== null ? (int) $donation['offer_id'] : null;
        $offer = $offerId !== null ? $this->offers->find($offerId) : null;

        if ($offer !== null) {
            $this->rewards->apply($offer, (int) $donation['user_id'], $donationId);
        }

        return true;
    }
}
