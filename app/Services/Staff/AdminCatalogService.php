<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\TorrentCategoryRepository;

/**
 * Gestion des catégories du catalogue par l'administration (FEATURES.md —
 * Catalogue). Attributs : AdminAttributeService ; badges : AdminBadgeService.
 *
 * Catégories, groupes d'attributs, valeurs et badges vivent en base : les
 * modifier ne demande pas de déploiement. Ce service garde les invariants que
 * les formulaires ne peuvent pas garantir seuls — slug unique, couleurs
 * valides, critère de badge connu — et refuse les suppressions qui
 * emporteraient des torrents ou des attributions.
 */
final class AdminCatalogService
{    public function __construct(
        private readonly TorrentCategoryRepository $categories,
        private readonly ModerationLogService $log,
        private readonly CatalogFormFields $fields,
    ) {
    }

    /**
     * Toutes les catégories, pour l'écran de gestion.
     *
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        return array_map(
            fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'position' => (int) $row['position'],
                'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'is_active' => (bool) $row['is_active'],
                'upload_permission' => $row['upload_permission'] === '' ? null : $row['upload_permission'],
                'is_adult' => (bool) $row['is_adult'],
                'torrent_count' => (int) $row['torrent_count'],
                'group_count' => (int) $row['group_count'],
            ],
            $this->categories->listFlatForAdmin(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function category(int $id): array
    {
        $row = $this->categories->findWithCounts($id)
            ?? throw new NotFoundException('Catégorie introuvable.');

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'position' => (int) $row['position'],
            'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
            'is_active' => (bool) $row['is_active'],
            'upload_permission' => $row['upload_permission'] === '' ? null : $row['upload_permission'],
            'is_adult' => (bool) $row['is_adult'],
            'torrent_count' => (int) $row['torrent_count'],
            'group_count' => (int) $row['group_count'],
        ];
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    public function categoryOptions(int $exceptId = 0): array
    {
        return $this->categories->parentsFor($exceptId);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createCategory(array $data, int $staffId): void
    {
        $name = $this->fields->requiredName($data, 120, 'nom');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);

        if ($this->categories->slugExists($slug)) {
            throw new ForbiddenException('Ce slug est déjà pris.');
        }

        $this->categories->insert([
            'name' => $name,
            'slug' => $slug,
            'position' => $this->fields->position($data),
            'parent_id' => $this->fields->nullableId($data['parent_id'] ?? null),
            'is_active' => (int) $this->fields->bool($data['is_active'] ?? false),
            'upload_permission' => $this->fields->nullableString($data['upload_permission'] ?? null, 80),
            'is_adult' => (int) $this->fields->bool($data['is_adult'] ?? false),
        ]);

        $this->log->record($staffId, 'catalog.category_created', 'category', 0, sprintf('%s (%s)', $name, $slug));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateCategory(int $id, array $data, int $staffId): void
    {
        $category = $this->category($id);
        $name = $this->fields->requiredName($data, 120, 'nom');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);

        if ($this->categories->slugExists($slug, $id)) {
            throw new ForbiddenException('Ce slug est déjà pris.');
        }

        $parentId = $this->fields->nullableId($data['parent_id'] ?? null);

        if ($parentId === $id) {
            throw new ForbiddenException('Une catégorie ne peut pas être son propre parent.');
        }

        $this->categories->update($id, [
            'name' => $name,
            'slug' => $slug,
            'position' => $this->fields->position($data),
            'parent_id' => $parentId,
            'is_active' => (int) $this->fields->bool($data['is_active'] ?? false),
            'upload_permission' => $this->fields->nullableString($data['upload_permission'] ?? null, 80),
            'is_adult' => (int) $this->fields->bool($data['is_adult'] ?? false),
        ]);

        $this->log->record($staffId, 'catalog.category_updated', 'category', $id, sprintf('%s (%s)', $name, $slug));
    }

    public function deleteCategory(int $id, int $staffId): void
    {
        $category = $this->category($id);

        if ($category['torrent_count'] > 0) {
            throw new ForbiddenException('Des torrents occupent cette catégorie : déplacez-les d\'abord.');
        }

        if ($category['group_count'] > 0) {
            throw new ForbiddenException('Des groupes d\'attributs dépendent de cette catégorie : supprimez-les d\'abord.');
        }

        $this->categories->delete($id);
        $this->log->record($staffId, 'catalog.category_deleted', 'category', $id, $category['name']);
    }
}
