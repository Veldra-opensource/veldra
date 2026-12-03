<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Text\Slug;
use AtlasTorrent\Repositories\PermissionRepository;
use AtlasTorrent\Repositories\TeamRepository;
use AtlasTorrent\Repositories\TeamRequestRepository;
use AtlasTorrent\Services\NotificationService;
use AtlasTorrent\Services\Staff\ModerationLogService;

/**
 * Demandes de création de team par les membres.
 *
 * Tout membre peut demander une team, mais seul le staff (team.manage) la
 * crée : le demandeur justifie que la team est bien la sienne (liens vers
 * ses releases, profils sur d'autres trackers, explication), le staff juge
 * sur pièces. C'est ce qui empêche de s'approprier le nom d'une team
 * existante ailleurs. Une fois acceptée, le demandeur en devient responsable.
 *
 * Un nom est réservé dès le dépôt : deux demandes en attente ne peuvent pas
 * viser la même team, et un nom déjà pris sur le site est refusé d'emblée.
 */
final class TeamRequestService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TeamRequestRepository $requests,
        private readonly TeamRepository $teams,
        private readonly PermissionRepository $permissions,
        private readonly NotificationService $notifier,
        private readonly ModerationLogService $log,
    ) {
    }

    /**
     * Page de demande : la demande en cours s'il y en a une, sinon le
     * formulaire, et les décisions passées avec leur motif.
     *
     * @return array{pending: array<string, mixed>|null, history: array<int, array<string, mixed>>}
     */
    public function forMember(int $userId): array
    {
        return [
            'pending' => $this->requests->pendingForUser($userId),
            'history' => $this->requests->closedForUser($userId),
        ];
    }

    /**
     * @throws ValidationException Nom déjà pris, ou demande déjà en cours.
     */
    public function submit(int $userId, string $name, ?string $description, ?string $color, string $proof): int
    {
        if ($this->requests->pendingForUser($userId) !== null) {
            throw new ValidationException([
                'name' => ['Vous avez déjà une demande en attente : patientez jusqu\'à la réponse du staff.'],
            ]);
        }

        $slug = Slug::make($name);

        if ($this->teams->slugExists($slug)) {
            throw new ValidationException(['name' => ['Une team porte déjà ce nom sur le site.']]);
        }

        if ($this->requests->slugPending($slug)) {
            throw new ValidationException(['name' => ['Ce nom fait déjà l\'objet d\'une demande en cours d\'examen.']]);
        }

        $id = $this->requests->open($userId, $name, $slug, $description, $color, $proof);

        foreach ($this->permissions->userIdsWith('team.manage') as $staffId) {
            $this->notifier->notify(
                (int) $staffId,
                'team.request_submitted',
                'Nouvelle demande de team : ' . $name,
                '/moderation/teams/demandes',
                $userId,
            );
        }

        return $id;
    }

    public function withdraw(int $userId, int $requestId): bool
    {
        return $this->requests->withdraw($requestId, $userId);
    }

    /**
     * @return array{pending: array<int, array<string, mixed>>, closed: array<int, array<string, mixed>>}
     */
    public function queue(): array
    {
        return [
            'pending' => array_map(
                static fn (array $request): array => $request + ['links' => self::links((string) $request['proof'])],
                $this->requests->pending(),
            ),
            'closed' => $this->requests->recentlyClosed(),
        ];
    }

    /**
     * Liens http(s) cités dans les preuves, pour que le staff les ouvre d'un
     * clic. Le texte reste affiché tel quel à côté : rien n'est interprété.
     *
     * @return array<int, string>
     */
    public static function links(string $proof): array
    {
        preg_match_all('~https?://[^\s<>"\']+~i', $proof, $matches);

        $links = array_map(static fn (string $url): string => rtrim($url, '.,;:!?)]'), $matches[0]);

        return array_values(array_unique(array_slice($links, 0, 20)));
    }

    public function pendingCount(): int
    {
        return $this->requests->pendingCount();
    }

    /**
     * Accepte la demande : la team est créée, le demandeur en est le
     * fondateur et le responsable.
     *
     * @return string Slug de la team créée.
     * @throws NotFoundException
     * @throws ValidationException Demande déjà traitée, ou nom pris entre-temps.
     */
    public function accept(int $requestId, int $staffId): string
    {
        $request = $this->pendingOrFail($requestId);
        $slug = (string) $request['slug'];

        if ($this->teams->slugExists($slug)) {
            throw new ValidationException([
                'request' => ['Une team porte déjà ce nom : refusez la demande en expliquant pourquoi.'],
            ]);
        }

        $userId = (int) $request['user_id'];

        $teamId = $this->connection->transaction(function () use ($request, $slug, $userId, $requestId, $staffId): int {
            $teamId = $this->teams->create(
                (string) $request['name'],
                $slug,
                $request['description'] !== null ? (string) $request['description'] : null,
                $request['color'] !== null ? (string) $request['color'] : null,
                $userId,
            );

            if (!$this->requests->close($requestId, 'accepted', $staffId, null, $teamId)) {
                throw new ValidationException(['request' => ['Cette demande a déjà été traitée.']]);
            }

            return $teamId;
        });

        $this->log->record($staffId, 'team.request_accepted', 'team', $teamId, (string) $request['name']);

        $this->notifier->notify(
            $userId,
            'team.request_accepted',
            'Votre team « ' . $request['name'] . ' » est créée : vous en êtes le responsable.',
            '/teams/' . $slug,
            $staffId,
        );

        return $slug;
    }

    /**
     * @throws NotFoundException
     * @throws ValidationException Demande déjà traitée.
     */
    public function refuse(int $requestId, int $staffId, string $reason): void
    {
        $request = $this->pendingOrFail($requestId);

        if (!$this->requests->close($requestId, 'refused', $staffId, $reason, null)) {
            throw new ValidationException(['request' => ['Cette demande a déjà été traitée.']]);
        }

        $this->log->record($staffId, 'team.request_refused', 'team_request', $requestId, $reason);

        $this->notifier->notify(
            (int) $request['user_id'],
            'team.request_refused',
            'Votre demande de team « ' . $request['name'] . ' » a été refusée.',
            '/teams/demande',
            $staffId,
        );
    }

    /**
     * @return array<string, mixed>
     * @throws NotFoundException
     * @throws ValidationException
     */
    private function pendingOrFail(int $requestId): array
    {
        $request = $this->requests->find($requestId) ?? throw new NotFoundException();

        if ($request['status'] !== 'pending') {
            throw new ValidationException(['request' => ['Cette demande a déjà été traitée.']]);
        }

        return $request;
    }
}
