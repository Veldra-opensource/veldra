<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\TeamJoinRequestRepository;
use AtlasTorrent\Repositories\TeamRepository;
use AtlasTorrent\Services\NotificationService;

/**
 * Composition d'une team, gérée par son responsable.
 *
 * Rejoindre une team n'est plus libre : un membre d'une team peut publier
 * sous son nom (UploadController), donc entrer sans l'accord du responsable
 * revenait à pouvoir signer des releases à sa place. Le membre demande, le
 * responsable accepte ou refuse, et peut retirer un membre ou passer la main.
 * Le staff garde la main sur tout depuis la modération des teams.
 */
final class TeamMembershipService
{
    public function __construct(
        private readonly TeamRepository $teams,
        private readonly TeamJoinRequestRepository $joinRequests,
        private readonly NotificationService $notifier,
    ) {
    }

    /**
     * Ce que la fiche d'une team doit savoir du visiteur.
     *
     * @return array{hasRequested: bool, joinRequests: array<int, array<string, mixed>>}
     */
    public function viewerState(int $teamId, int $userId, bool $isLeader): array
    {
        return [
            'hasRequested' => $userId > 0 && $this->joinRequests->has($teamId, $userId),
            'joinRequests' => $isLeader ? $this->joinRequests->forTeam($teamId) : [],
        ];
    }

    /**
     * @return bool true si une nouvelle demande a été déposée.
     * @throws NotFoundException
     */
    public function requestJoin(string $slug, int $userId): bool
    {
        $team = $this->team($slug);
        $teamId = (int) $team['id'];

        if ($this->teams->isMember($teamId, $userId) || !$this->joinRequests->open($teamId, $userId)) {
            return false;
        }

        $leaderId = $this->teams->leaderId($teamId);

        if ($leaderId !== null) {
            $this->notifier->notify(
                $leaderId,
                'team.join_request',
                'Nouvelle demande pour rejoindre ' . $team['name'],
                '/teams/' . $slug,
                $userId,
            );
        }

        return true;
    }

    /**
     * @throws NotFoundException
     */
    public function cancelJoin(string $slug, int $userId): void
    {
        $this->joinRequests->remove((int) $this->team($slug)['id'], $userId);
    }

    /**
     * Le responsable ne part pas en laissant une team sans tête : il passe
     * d'abord la main, ou il est le dernier à partir.
     *
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function leave(string $slug, int $userId): void
    {
        $teamId = (int) $this->team($slug)['id'];

        if ($this->teams->isLeader($teamId, $userId) && $this->teams->memberCount($teamId) > 1) {
            throw new ForbiddenException('Nommez d\'abord un autre responsable avant de quitter la team.');
        }

        $this->teams->removeMember($teamId, $userId);
    }

    /**
     * @return bool false si la demande n'existait plus.
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function accept(string $slug, int $leaderId, int $userId): bool
    {
        $team = $this->ledTeam($slug, $leaderId);
        $teamId = (int) $team['id'];

        if (!$this->joinRequests->remove($teamId, $userId)) {
            return false;
        }

        $this->teams->addMember($teamId, $userId);

        $this->notifier->notify(
            $userId,
            'team.join_accepted',
            'Vous faites maintenant partie de ' . $team['name'],
            '/teams/' . $slug,
            $leaderId,
        );

        return true;
    }

    /**
     * Refus silencieux : le membre voit seulement que sa demande n'est plus
     * en attente, sans notification qui ressemblerait à un rejet public.
     *
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function refuse(string $slug, int $leaderId, int $userId): void
    {
        $this->joinRequests->remove((int) $this->ledTeam($slug, $leaderId)['id'], $userId);
    }

    /**
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function remove(string $slug, int $leaderId, int $userId): void
    {
        $teamId = (int) $this->ledTeam($slug, $leaderId)['id'];

        if ($userId === $leaderId) {
            throw new ForbiddenException('Le responsable ne peut pas se retirer lui-même : quittez la team.');
        }

        $this->teams->removeMember($teamId, $userId);
    }

    /**
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function promote(string $slug, int $leaderId, int $userId): void
    {
        $teamId = (int) $this->ledTeam($slug, $leaderId)['id'];

        if (!$this->teams->isMember($teamId, $userId)) {
            throw new ForbiddenException('Ce membre ne fait pas partie de la team.');
        }

        $this->teams->setLeader($teamId, $userId);
    }

    /**
     * @return array<string, mixed>
     * @throws NotFoundException
     */
    private function team(string $slug): array
    {
        return $this->teams->findBySlug($slug) ?? throw new NotFoundException();
    }

    /**
     * @return array<string, mixed>
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    private function ledTeam(string $slug, int $leaderId): array
    {
        $team = $this->team($slug);

        if ($leaderId <= 0 || !$this->teams->isLeader((int) $team['id'], $leaderId)) {
            throw new ForbiddenException();
        }

        return $team;
    }
}
