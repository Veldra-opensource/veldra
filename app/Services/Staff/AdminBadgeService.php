<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\BadgeRepository;

/**
 * Gestion des badges par l'administration : catalogue, création, édition,
 * suppression — critère d'obtention connu et couleur valide garantis.
 */
final class AdminBadgeService
{
    /**
     * Critères d'obtention connus de BadgeService::measure().
     *
     * @var list<string>
     */
    public const BADGE_RULES = [
        'reputation',
        'forum_posts',
        'seniority_days',
        'seedtime_hours',
        'ratio_percent',
        'upload_gb',
        'level',
        'torrents_published',
        'published_gb',
        'downloads_received',
        'forum_topics',
        'forum_solutions',
        'torrent_comments',
        'invites_used',
        'bonus_earned',
        'hit_and_runs_cleared',
        'favorites',
    ];

    /** @var list<string> */
    public const BADGE_RULE_LABELS = [
        'reputation' => 'Réputation',
        'forum_posts' => 'Messages au forum',
        'seniority_days' => 'Ancienneté (jours)',
        'seedtime_hours' => 'Temps de seed (heures)',
        'ratio_percent' => 'Ratio (×100)',
        'upload_gb' => 'Upload effectif (Go)',
        'level' => 'Niveau',
        'torrents_published' => 'Torrents publiés',
        'published_gb' => 'Volume publié (Go)',
        'downloads_received' => 'Téléchargements reçus sur ses torrents',
        'forum_topics' => 'Sujets créés',
        'forum_solutions' => 'Solutions marquées',
        'torrent_comments' => 'Commentaires de torrents',
        'invites_used' => 'Invitations utilisées',
        'bonus_earned' => 'Points gagnés (total)',
        'hit_and_runs_cleared' => 'Hit and run réglés',
        'favorites' => 'Favoris reçus',
    ];

    public function __construct(
        private readonly BadgeRepository $badges,
        private readonly ModerationLogService $log,
        private readonly CatalogFormFields $fields,
    ) {
    }

    /**
     * Catalogue complet des badges, pour l'écran de gestion.
     *
     * @return array<int, array<string, mixed>>
     */
    public function badges(): array
    {
        return array_map(
            fn (array $row): array => [
                'id' => (int) $row['id'],
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'icon' => (string) $row['icon'],
                'color' => (string) $row['color'],
                'rule' => $row['rule'] === null ? null : (string) $row['rule'],
                'threshold' => (int) $row['threshold'],
                'reward_points' => (int) $row['reward_points'],
                'position' => (int) $row['position'],
                'award_count' => $row['award_count'] ?? 0,
            ],
            $this->badges->catalogForAdmin(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function badge(int $id): array
    {
        $row = $this->badges->find($id) ?? throw new NotFoundException('Badge introuvable.');

        return [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'icon' => (string) $row['icon'],
            'color' => (string) $row['color'],
            'rule' => $row['rule'] === null ? null : (string) $row['rule'],
            'threshold' => (int) $row['threshold'],
            'reward_points' => (int) $row['reward_points'],
            'position' => (int) $row['position'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createBadge(array $data, int $staffId): void
    {
        $badge = $this->badgeFields($data);

        if ($this->badges->slugExists($badge['slug'])) {
            throw new ForbiddenException('Ce slug est déjà pris.');
        }

        $this->badges->insert($badge);
        $this->log->record($staffId, 'catalog.badge_created', 'badge', 0, sprintf('%s (%s)', $badge['name'], $badge['slug']));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateBadge(int $id, array $data, int $staffId): void
    {
        $this->badge($id);
        $badge = $this->badgeFields($data);

        if ($this->badges->slugExists($badge['slug'], $id)) {
            throw new ForbiddenException('Ce slug est déjà pris.');
        }

        $this->badges->update($id, $badge);
        $this->log->record($staffId, 'catalog.badge_updated', 'badge', $id, sprintf('%s (%s)', $badge['name'], $badge['slug']));
    }

    public function deleteBadge(int $id, int $staffId): void
    {
        $badge = $this->badge($id);

        if ($this->badges->countAwards($id) > 0) {
            throw new ForbiddenException('Des membres portent ce badge : retirez-les d\'abord.');
        }

        $this->badges->delete($id);
        $this->log->record($staffId, 'catalog.badge_deleted', 'badge', $id, $badge['name']);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function badgeFields(array $data): array
    {
        $name = $this->fields->requiredName($data, 80, 'nom');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);
        $description = mb_substr(trim((string) ($data['description'] ?? '')), 0, 255);
        $color = mb_strtolower(trim((string) ($data['color'] ?? '')));

        if ($color === '') {
            $color = '#4f7cff';
        }

        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
            throw new ForbiddenException('La couleur doit être au format #rrggbb.');
        }

        $ruleRaw = trim((string) ($data['rule'] ?? ''));
        $rule = $ruleRaw === '' ? null : $ruleRaw;

        if ($rule !== null && !in_array($rule, self::BADGE_RULES, true)) {
            throw new ForbiddenException('Critère de badge inconnu.');
        }

        if ($rule !== null && (int) ($data['threshold'] ?? 0) < 0) {
            throw new ForbiddenException('Le palier ne peut pas être négatif.');
        }

        return [
            'slug' => $slug,
            'name' => $name,
            'description' => $description,
            'icon' => mb_substr(trim((string) ($data['icon'] ?? 'trophy')), 0, 30) ?: 'trophy',
            'color' => $color,
            'rule' => $rule,
            'threshold' => max(0, (int) ($data['threshold'] ?? 0)),
            'reward_points' => max(0, (int) ($data['reward_points'] ?? 0)),
            'position' => $this->fields->position($data),
        ];
    }
}
