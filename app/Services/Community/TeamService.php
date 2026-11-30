<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Community;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\TeamRepository;
use AtlasTorrent\Repositories\TorrentFavoriteRepository;
use AtlasTorrent\Repositories\TorrentRepository;
use AtlasTorrent\Services\PreferenceService;

/**
 * Teams : liste, détail, création, adhésion, personnalisation.
 *
 * La création est réservée au staff (permission team.manage, portée par le
 * middleware des routes) ; tout membre peut rejoindre ou quitter une team.
 * La personnalisation (nom, description, couleur, animation) est réservée au
 * responsable. Les torrents d'une team sont listés avec les favoris du
 * visiteur résolus, comme dans le catalogue.
 */
final class TeamService
{
    /**
     * Animations proposées au responsable, clé => libellé.
     *
     * Liste blanche : la colonne teams.animation ne stocke que ces clés, et
     * chaque effet est décrit en CSS du site — jamais de style fourni par
     * l'utilisateur (SECURITY.md).
     */
    public const ANIMATIONS = [
        'none' => 'Aucune',
        'pulse' => 'Pulsation',
        'float' => 'Flottement',
        'glow' => 'Lueur',
        'shine' => 'Reflet',
        'bounce' => 'Rebond',
        'wiggle' => 'Oscillation',
        'rainbow' => 'Arc-en-ciel',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Connection $connection,
        private readonly TeamRepository $teams,
        private readonly TorrentRepository $torrents,
        private readonly TorrentFavoriteRepository $favorites,
        private readonly PreferenceService $preferences,
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return array_map(
            fn (array $team): array => $this->withAnimationClass($team),
            $this->teams->allWithCounts(),
        );
    }

    /**
     * Détail d'une team : fiche, membres, torrents paginés.
     *
     * @return array<string, mixed>
     * @throws NotFoundException
     */
    public function show(string $slug, int $userId, int $page): array
    {
        $team = $this->teams->findBySlug($slug) ?? throw new NotFoundException();
        $teamId = (int) $team['id'];

        $perPage = max(1, (int) $this->config->get('site.pagination.torrents', 25));
        $favoriteIds = $userId > 0 ? $this->favorites->idsForUser($userId) : [];
        $hideAdult = $userId > 0 && $this->preferences->enabled($userId, 'display.hide_adult');
        $items = $this->torrents->paginateByTeam(
            $teamId,
            $perPage,
            max(0, ($page - 1) * $perPage),
            $favoriteIds,
            $userId,
            $hideAdult,
        );
        $total = $this->torrents->countByTeam($teamId, $hideAdult);

        return [
            'team' => $this->withAnimationClass($team),
            'members' => $this->teams->members($teamId),
            'isMember' => $userId > 0 && $this->teams->isMember($teamId, $userId),
            'isLeader' => $userId > 0 && $this->teams->isLeader($teamId, $userId),
            'torrents' => [
                'items' => $items,
                'page' => $page,
                'perPage' => $perPage,
                'total' => $total,
                'pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * Classe CSS de l'effet choisi, prête pour la vue.
     *
     * @param array<string, mixed> $team
     * @return array<string, mixed>
     */
    private function withAnimationClass(array $team): array
    {
        $animation = isset($team['animation']) && array_key_exists((string) $team['animation'], self::ANIMATIONS)
            ? (string) $team['animation']
            : null;

        $team['animation_class'] = $animation !== null && $animation !== 'none'
            ? ' team__mark--' . $animation
            : '';

        return $team;
    }

    public function slugExists(string $slug): bool
    {
        return $this->teams->slugExists($slug);
    }

    /**
     * Crée une team et y fait entrer son fondateur.
     *
     * Le responsable affiché est le membre le plus ancien : sans cette
     * adhésion, une team fraîchement créée n'aurait ni membre ni responsable,
     * et apparaîtrait comme une coquille vide.
     */
    public function create(string $name, string $slug, ?string $description, ?string $color, int $createdBy, ?string $animation = null): int
    {
        return $this->connection->transaction(function () use ($name, $slug, $description, $color, $createdBy, $animation): int {
            $teamId = $this->teams->create($name, $slug, $description, $color, $createdBy, $animation);
            $this->teams->addMember($teamId, $createdBy, 'leader');

            return $teamId;
        });
    }

    public function join(string $slug, int $userId): void
    {
        $team = $this->teams->findBySlug($slug) ?? throw new NotFoundException();

        $this->teams->addMember((int) $team['id'], $userId);
    }

    public function leave(string $slug, int $userId): void
    {
        $team = $this->teams->findBySlug($slug) ?? throw new NotFoundException();

        $this->teams->removeMember((int) $team['id'], $userId);
    }

    /**
     * Données du formulaire de personnalisation.
     *
     * @return array{team: array<string, mixed>, animations: array<string, string>}
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function edit(string $slug, int $userId): array
    {
        $team = $this->teams->findBySlug($slug) ?? throw new NotFoundException();

        if ($userId <= 0 || !$this->teams->isLeader((int) $team['id'], $userId)) {
            throw new ForbiddenException();
        }

        return [
            'team' => $team,
            'animations' => self::ANIMATIONS,
        ];
    }

    /**
     * Personnalisation réservée au responsable de la team.
     *
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function update(string $slug, int $userId, string $name, ?string $description, ?string $color, ?string $animation): void
    {
        $team = $this->teams->findBySlug($slug) ?? throw new NotFoundException();
        $teamId = (int) $team['id'];

        if ($userId <= 0 || !$this->teams->isLeader($teamId, $userId)) {
            throw new ForbiddenException();
        }

        $this->teams->updateProfile($teamId, $name, $description, $color, $animation);
    }
}
