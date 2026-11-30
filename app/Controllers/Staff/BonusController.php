<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Staff;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\Validation\Validator;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Repositories\RoleRepository;
use AtlasTorrent\Repositories\UserRepository;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\BonusService;

/**
 * Attribution de points bonus par le staff.
 *
 * Deux gestes sur une seule page : créditer un membre précis, ou distribuer à
 * tout un rôle. Les séparer en deux écrans obligerait à choisir avant de savoir
 * ce qu'on veut faire.
 *
 * Tout passe par le registre `bonus_events` : le solde reste la somme des
 * mouvements, et chaque attribution garde la trace de qui l'a décidée.
 */
final class BonusController extends Controller
{
    /** Garde-fou : au-delà, c'est une faute de frappe, pas une intention. */
    private const MAX_DELTA = 100000.0;

    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly BonusService $bonus,
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
    ) {
        parent::__construct($view, $session);
    }

    public function index(): Response
    {
        return $this->render('staff.bonus', [
            'title' => 'Points bonus',
            'active' => 'staff-bonus',
            'roles' => $this->roles->allOrdered(),
            'recent' => $this->bonus->recentGrants(),
            'pointsPerGigabyte' => $this->bonus->pointsPerGigabyte(),
        ]);
    }

    /**
     * Crédite ou débite un membre désigné par son pseudo.
     */
    public function grant(Request $request): Response
    {
        $data = Validator::make($request->all(), [
            'username' => 'required|string|max:32',
            'amount' => 'required|numeric',
        ], [
            'username.required' => 'Indiquez le pseudo du membre.',
            'amount.required' => 'Indiquez un nombre de points.',
            'amount.numeric' => 'Le nombre de points doit être un nombre.',
        ])->validate();

        $membre = $this->users->findByUsername(trim((string) $data['username']));

        if ($membre === null) {
            $this->flash('danger', 'Aucun membre ne porte ce pseudo.');

            return $this->redirect('/moderation/bonus');
        }

        $montant = $this->boundedAmount((float) $data['amount']);
        $solde = $this->bonus->grant($membre->id, $montant, (int) $this->auth->id());

        $this->flash('success', sprintf(
            '%s points attribués à %s. Nouveau solde : %s.',
            $this->format($montant),
            $membre->username,
            $this->format($solde),
        ));

        return $this->redirect('/moderation/bonus');
    }

    /**
     * Distribue le même montant à tous les membres d'un rôle.
     */
    public function grantRole(Request $request): Response
    {
        $data = Validator::make($request->all(), [
            'role_id' => 'required|integer',
            'amount' => 'required|numeric',
        ], [
            'role_id.required' => 'Choisissez un rôle.',
            'amount.numeric' => 'Le nombre de points doit être un nombre.',
        ])->validate();

        $membres = $this->users->idsByRole((int) $data['role_id']);

        if ($membres === []) {
            $this->flash('danger', 'Aucun membre ne porte ce rôle.');

            return $this->redirect('/moderation/bonus');
        }

        $montant = $this->boundedAmount((float) $data['amount']);
        $credites = $this->bonus->grantMany($membres, $montant, (int) $this->auth->id());

        $this->flash('success', sprintf(
            '%s points attribués à %d membre%s.',
            $this->format($montant),
            $credites,
            $credites > 1 ? 's' : '',
        ));

        return $this->redirect('/moderation/bonus');
    }

    /**
     * Un montant hors de proportion vient d'une frappe, pas d'une décision.
     */
    private function boundedAmount(float $amount): float
    {
        return max(-self::MAX_DELTA, min(self::MAX_DELTA, round($amount, 2)));
    }

    private function format(float $points): string
    {
        return number_format($points, 2, ',', ' ');
    }
}
