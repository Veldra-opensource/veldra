<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\Donation\DonationOfferService;

/**
 * Offres de la boutique de dons, côté administration.
 */
final class AdminDonationOfferController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly DonationOfferService $offers,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('admin.donation-offers.index', [
            'title' => 'Offres de la boutique de dons',
            'active' => 'admin-donation',
            'offers' => $this->offers->allOrdered(),
        ]);
    }

    public function create(): Response
    {
        return $this->render('admin.donation-offers.form', [
            'title' => 'Créer une offre',
            'active' => 'admin-donation',
            'offer' => null,
        ]);
    }

    public function store(Request $request): Response
    {
        $data = $this->readForm($request);

        $result = $this->offers->create(
            $data['name'],
            $data['description'],
            $data['priceCents'],
            $data['allowCustomAmount'],
            $data['rewardType'],
            $data['rewardValue'],
        );

        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);

        return $this->redirect($result['ok'] ? '/administration/donation/offres' : '/administration/donation/offres/creer');
    }

    public function edit(Request $request): Response
    {
        $offer = $this->offer((int) $request->route('id'));

        return $this->render('admin.donation-offers.form', [
            'title' => 'Modifier l’offre',
            'active' => 'admin-donation',
            'offer' => $offer,
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->route('id');
        $this->offer($id);

        $data = $this->readForm($request);
        $isActive = $request->input('is_active') !== null;
        $position = max(0, (int) $request->input('position', 0));

        $result = $this->offers->update(
            $id,
            $data['name'],
            $data['description'],
            $data['priceCents'],
            $data['allowCustomAmount'],
            $data['rewardType'],
            $data['rewardValue'],
            $position,
            $isActive,
        );

        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);

        return $this->redirect('/administration/donation/offres/' . $id . '/modifier');
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->route('id');
        $this->offer($id);

        $this->offers->delete($id);
        $this->flash('success', 'Offre supprimée.');

        return $this->redirect('/administration/donation/offres');
    }

    /**
     * @return array<string, mixed>
     */
    private function offer(int $id): array
    {
        return $this->offers->find($id) ?? throw new NotFoundException('Offre introuvable.');
    }

    /**
     * @return array{name: string, description: string, priceCents: int, allowCustomAmount: bool, rewardType: string, rewardValue: int}
     */
    private function readForm(Request $request): array
    {
        $prix = (float) $request->input('price', 0);

        return [
            'name' => trim((string) $request->input('name', '')),
            'description' => trim((string) $request->input('description', '')),
            'priceCents' => max(0, (int) round($prix * 100)),
            'allowCustomAmount' => $request->input('allow_custom_amount') !== null,
            'rewardType' => (string) $request->input('reward_type', 'none'),
            'rewardValue' => max(0, (int) $request->input('reward_value', 0)),
        ];
    }
}
