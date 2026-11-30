<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Donation\DonationCheckoutService;
use AtlasTorrent\Services\Donation\DonationService;

/**
 * Page Donation : moyens d'information et boutique d'offres réelles.
 *
 * Masquée comme une page inexistante quand elle est désactivée, plutôt que
 * refusée : un site qui ne propose pas de don n'a pas à l'annoncer.
 */
final class DonationController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly DonationService $donation,
        private readonly DonationCheckoutService $checkout,
        private readonly AuthService $auth,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        $this->guard();

        return $this->render('donation.index', [
            'title' => 'Donation',
            'active' => 'dashboard',
            'donation' => $this->donation->configuration(),
            'offers' => $this->donation->offers(),
            'cardEnabled' => $this->donation->cardEnabled(),
            'goal' => $this->donation->goal(),
        ]);
    }

    public function checkout(Request $request): Response
    {
        $this->guard();

        $offerId = (int) $request->input('offer_id', 0);
        $method = (string) $request->input('method', '');
        $montant = $request->input('montant');
        $customAmountCents = is_numeric($montant) ? (int) round(((float) $montant) * 100) : null;

        $result = $this->checkout->start((int) $this->auth->id(), $offerId, $method, $customAmountCents);

        if (!$result['ok']) {
            $this->flash('error', $result['message']);

            return $this->redirect('/donation');
        }

        if (isset($result['redirect'])) {
            return $this->redirect($result['redirect']);
        }

        $this->flash('success', $result['message']);

        return $this->redirect('/donation');
    }

    public function success(): Response
    {
        $this->guard();

        $this->flash('success', 'Merci pour votre don ! Il est confirmé dès que le paiement l’est de son côté — quelques secondes en général.');

        return $this->redirect('/donation');
    }

    public function cancel(): Response
    {
        $this->guard();

        $this->flash('info', 'Paiement annulé, aucun montant n’a été débité.');

        return $this->redirect('/donation');
    }

    private function guard(): void
    {
        if (!$this->donation->enabled()) {
            throw new NotFoundException();
        }
    }
}
