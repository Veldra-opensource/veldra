<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Exceptions\ForbiddenException;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Repositories\TorrentAttributeRepository;

/**
 * Gestion des groupes d'attributs et de leurs valeurs, par catégorie.
 * Refuse les suppressions qui emporteraient des attributions de torrents.
 */
final class AdminAttributeService
{
    public function __construct(
        private readonly TorrentAttributeRepository $attributes,
        private readonly AdminCatalogService $catalog,
        private readonly ModerationLogService $log,
        private readonly CatalogFormFields $fields,
    ) {
    }

    /**
     * Groupes et valeurs d'une catégorie, avec leur usage.
     *
     * @return array<int, array<string, mixed>>
     */
    public function groups(int $categoryId): array
    {
        $groups = $this->attributes->groupsForCategory($categoryId);

        foreach ($groups as &$group) {
            $group['values'] = array_map(
                static fn (array $value): array => [
                    'id' => (int) $value['id'],
                    'slug' => (string) $value['slug'],
                    'name' => (string) $value['name'],
                    'uses' => 0,
                ],
                $group['values'],
            );

            $uses = $this->attributes->countGroupUses((int) $group['id']);
            $group['uses'] = $uses;
        }
        unset($group);

        return $groups;
    }

    /**
     * Une valeur d'attribut, pour son formulaire d'édition.
     *
     * @return array<string, mixed>
     */
    public function value(int $id): array
    {
        $row = $this->attributes->value($id) ?? throw new NotFoundException('Valeur d\'attribut introuvable.');

        return [
            'id' => (int) $row['id'],
            'group_id' => (int) $row['group_id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'position' => (int) $row['position'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createGroup(int $categoryId, array $data, int $staffId): void
    {
        $this->catalog->category($categoryId);
        $name = $this->fields->requiredName($data, 80, 'nom de groupe');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);

        if ($this->attributes->groupSlugExists($categoryId, $slug)) {
            throw new ForbiddenException('Ce slug de groupe est déjà pris dans cette catégorie.');
        }

        $this->attributes->insertGroup([
            'category_id' => $categoryId,
            'slug' => $slug,
            'name' => $name,
            'is_multiple' => (int) $this->fields->bool($data['is_multiple'] ?? false),
            'is_required' => (int) $this->fields->bool($data['is_required'] ?? false),
            'position' => $this->fields->position($data),
        ]);

        $this->log->record($staffId, 'catalog.group_created', 'category', $categoryId, sprintf('%s (%s)', $name, $slug));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateGroup(int $groupId, array $data, int $staffId): void
    {
        $group = $this->attributes->group($groupId)
            ?? throw new NotFoundException('Groupe d\'attributs introuvable.');

        $name = $this->fields->requiredName($data, 80, 'nom de groupe');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);

        if ($this->attributes->groupSlugExists((int) $group['category_id'], $slug, $groupId)) {
            throw new ForbiddenException('Ce slug de groupe est déjà pris dans cette catégorie.');
        }

        $this->attributes->updateGroup($groupId, [
            'slug' => $slug,
            'name' => $name,
            'is_multiple' => (int) $this->fields->bool($data['is_multiple'] ?? false),
            'is_required' => (int) $this->fields->bool($data['is_required'] ?? false),
            'position' => $this->fields->position($data),
        ]);

        $this->log->record($staffId, 'catalog.group_updated', 'category', (int) $group['category_id'], sprintf('%s (%s)', $name, $slug));
    }

    public function deleteGroup(int $groupId, int $staffId): void
    {
        $group = $this->attributes->group($groupId)
            ?? throw new NotFoundException('Groupe d\'attributs introuvable.');

        if ($this->attributes->countGroupUses($groupId) > 0) {
            throw new ForbiddenException('Des torrents portent des attributs de ce groupe : retirez-les d\'abord.');
        }

        $this->attributes->deleteGroup($groupId);
        $this->log->record($staffId, 'catalog.group_deleted', 'category', (int) $group['category_id'], (string) $group['name']);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createValue(int $groupId, array $data, int $staffId): void
    {
        $group = $this->attributes->group($groupId)
            ?? throw new NotFoundException('Groupe d\'attributs introuvable.');

        $name = $this->fields->requiredName($data, 80, 'nom de valeur');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);

        if ($this->attributes->valueSlugExists($groupId, $slug)) {
            throw new ForbiddenException('Ce slug de valeur est déjà pris dans ce groupe.');
        }

        $this->attributes->insertValue([
            'group_id' => $groupId,
            'slug' => $slug,
            'name' => $name,
            'position' => $this->fields->position($data),
        ]);

        $this->log->record($staffId, 'catalog.value_created', 'category', (int) $group['category_id'], sprintf('%s › %s', (string) $group['name'], $name));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateValue(int $valueId, array $data, int $staffId): void
    {
        $value = $this->attributes->value($valueId)
            ?? throw new NotFoundException('Valeur d\'attribut introuvable.');

        $name = $this->fields->requiredName($data, 80, 'nom de valeur');
        $slug = $this->fields->slug($data['slug'] ?? null, $name);

        if ($this->attributes->valueSlugExists((int) $value['group_id'], $slug, $valueId)) {
            throw new ForbiddenException('Ce slug de valeur est déjà pris dans ce groupe.');
        }

        $this->attributes->updateValue($valueId, [
            'slug' => $slug,
            'name' => $name,
            'position' => $this->fields->position($data),
        ]);

        $group = $this->attributes->group((int) $value['group_id']);
        $this->log->record($staffId, 'catalog.value_updated', 'category', $group === null ? null : (int) $group['category_id'], sprintf('%s › %s', $group['name'] ?? '?', $name));
    }

    public function deleteValue(int $valueId, int $staffId): void
    {
        $value = $this->attributes->value($valueId)
            ?? throw new NotFoundException('Valeur d\'attribut introuvable.');

        if ($this->attributes->countValueUses($valueId) > 0) {
            throw new ForbiddenException('Des torrents portent cet attribut : retirez-le d\'abord.');
        }

        $group = $this->attributes->group((int) $value['group_id']);
        $this->attributes->deleteValue($valueId);
        $this->log->record($staffId, 'catalog.value_deleted', 'category', $group === null ? null : (int) $group['category_id'], sprintf('%s › %s', $group['name'] ?? '?', (string) $value['name']));
    }
}
