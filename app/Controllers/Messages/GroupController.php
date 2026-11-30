<?php

declare(strict_types=1);

namespace AtlasTorrent\Controllers\Messages;

use AtlasTorrent\Core\Controller;
use AtlasTorrent\Core\Http\Request;
use AtlasTorrent\Core\Http\Response;
use AtlasTorrent\Core\Session\SessionStore;
use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\AuthService;
use AtlasTorrent\Services\Messages\ConversationMembershipService;

/**
 * Composition des conversations : membres, nom du groupe, archivage, départ.
 *
 * Séparé de MessageController : écrire un message et administrer un groupe sont
 * deux responsabilités distinctes. Les règles de droit vivent dans le service ;
 * ce contrôleur se contente de valider l'entrée et de choisir la réponse.
 */
final class GroupController extends Controller
{
    public function __construct(
        View $view,
        SessionStore $session,
        private readonly AuthService $auth,
        private readonly ConversationMembershipService $membership,
    ) {
        parent::__construct($view, $session);
    }

    /** Ajoute un membre. Ouvert à tous les participants. */
    public function addMember(Request $request): Response
    {
        $conversationId = (int) $request->route('id');

        $data = $this->validate($request, [
            'username' => 'required|string|min:3|max:32',
        ], [
            'username.required' => 'Indiquez le pseudo du membre à ajouter.',
        ]);

        $this->flash('success', $this->membership->addMember(
            $conversationId,
            (int) $this->auth->id(),
            (string) $data['username'],
        ));

        return $this->redirect('/messages/' . $conversationId);
    }

    /** Retire un membre. Réservé au propriétaire du groupe. */
    public function removeMember(Request $request): Response
    {
        $conversationId = (int) $request->route('id');

        $this->flash('success', $this->membership->removeMember(
            $conversationId,
            (int) $this->auth->id(),
            (int) $request->route('userId'),
        ));

        return $this->redirect('/messages/' . $conversationId);
    }

    /** Renomme le groupe. Réservé au propriétaire. */
    public function rename(Request $request): Response
    {
        $conversationId = (int) $request->route('id');

        $data = $this->validate($request, ['subject' => 'nullable|string|max:190']);

        $this->membership->rename(
            $conversationId,
            (int) $this->auth->id(),
            (string) ($data['subject'] ?? ''),
        );

        $this->flash('success', 'Groupe renommé.');

        return $this->redirect('/messages/' . $conversationId);
    }

    /** Confie la gestion du groupe à un autre membre. */
    public function transfer(Request $request): Response
    {
        $conversationId = (int) $request->route('id');

        $this->flash('success', $this->membership->transferOwnership(
            $conversationId,
            (int) $this->auth->id(),
            (int) $request->route('userId'),
        ));

        return $this->redirect('/messages/' . $conversationId);
    }

    /** Épingle ou détache la conversation en tête de boîte. */
    public function togglePin(Request $request): Response
    {
        $conversationId = (int) $request->route('id');
        $epingler = $request->string('etat') !== 'off';

        $this->membership->setPinned($conversationId, (int) $this->auth->id(), $epingler);
        $this->flash('success', $epingler ? 'Conversation épinglée.' : 'Conversation détachée.');

        return $this->back($request, '/messages');
    }

    /** Remet la conversation en non lue. */
    public function markUnread(Request $request): Response
    {
        $this->membership->markUnread((int) $request->route('id'), (int) $this->auth->id());
        $this->flash('success', 'Conversation marquée comme non lue.');

        return $this->redirect('/messages');
    }

    public function archive(Request $request): Response
    {
        $this->membership->archive((int) $request->route('id'), (int) $this->auth->id());
        $this->flash('success', 'Conversation archivée.');

        return $this->back($request, '/messages');
    }

    public function unarchive(Request $request): Response
    {
        $this->membership->unarchive((int) $request->route('id'), (int) $this->auth->id());
        $this->flash('success', 'Conversation restaurée.');

        return $this->back($request, '/messages/archives');
    }

    /**
     * Quitte la conversation.
     *
     * Ce n'est pas une suppression : les autres membres conservent le fil
     * intact. La conversation ne disparaît qu'au départ du dernier membre.
     */
    public function leave(Request $request): Response
    {
        $this->membership->leave((int) $request->route('id'), (int) $this->auth->id());
        $this->flash('success', 'Vous avez quitté la conversation.');

        return $this->redirect('/messages');
    }
}
