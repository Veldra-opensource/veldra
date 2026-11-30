<?php

declare(strict_types=1);

/**
 * Gestion des catégories : liste, création et édition.
 *
 * Le formulaire de création devient formulaire d'édition quand une catégorie
 * est visée via `?modifier=`. Une suppression est refusée côté service quand
 * des torrents ou des groupes d'attributs en dépendent.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $categories
 * @var array<int, array{id: int, name: string}> $parents
 * @var array<string, mixed>|null $edition
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

$edition ??= null;
$cible = $edition ?? [];
$nom = (string) ($cible['name'] ?? '');
$slug = (string) ($cible['slug'] ?? '');
$position = (string) ($cible['position'] ?? '100');
$parentId = (int) ($cible['parent_id'] ?? 0);
$isActive = (int) ($cible['is_active'] ?? 1) === 1;
$isAdult = (int) ($cible['is_adult'] ?? 0) === 1;
$permission = (string) ($cible['upload_permission'] ?? '');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Catégories</h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/catalogue">&larr; Catalogue</a>
        </p>
    </div>
</header>

<form class="form" method="post"
      action="<?= $edition === null ? '/administration/catalogue/categories/stocker' : '/administration/catalogue/categories/' . (int) $edition['id'] ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
    <section class="card settings__card">
        <h3 class="settings__section"><?= $edition === null ? 'Nouvelle catégorie' : 'Modifier — ' . e($edition['name']) ?></h3>

        <div class="field">
            <label class="field__label" for="cat-nom">Nom</label>
            <input class="field__input" id="cat-nom" type="text" name="name"
                   value="<?= e($nom) ?>" maxlength="120" required>
        </div>

        <div class="field">
            <label class="field__label" for="cat-slug">Slug</label>
            <input class="field__input" id="cat-slug" type="text" name="slug"
                   value="<?= e($slug) ?>" maxlength="60" placeholder="laissez vide pour générer">
        </div>

        <div class="field">
            <label class="field__label" for="cat-position">Position</label>
            <input class="field__input" id="cat-position" type="number" name="position"
                   value="<?= e($position) ?>" min="0" max="9999">
        </div>

        <?php if ($parents !== []) : ?>
            <div class="field">
                <label class="field__label" for="cat-parent">Catégorie parente</label>
                <select class="field__input" id="cat-parent" name="parent_id">
                    <option value="0">— Racine —</option>
                    <?php foreach ($parents as $parent) : ?>
                        <option value="<?= e((string) $parent['id']) ?>" <?= $parentId === (int) $parent['id'] ? 'selected' : '' ?>>
                            <?= e($parent['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="field">
            <label class="field__label" for="cat-permission">Publication réservée</label>
            <input class="field__input" id="cat-permission" type="text" name="upload_permission"
                   value="<?= e($permission) ?>" maxlength="80"
                   placeholder="permission exigée, ou vide pour tous">
        </div>

        <label class="field field--checkbox">
            <input class="field__checkbox" type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
            <span class="field__label">Visible dans le catalogue</span>
        </label>

        <label class="field field--checkbox">
            <input class="field__checkbox" type="checkbox" name="is_adult" value="1" <?= $isAdult ? 'checked' : '' ?>>
            <span class="field__label">Contenu adulte</span>
        </label>

        <div class="form-actions">
            <button class="button button--primary" type="submit">
                <?= $edition === null ? 'Créer' : 'Enregistrer' ?>
            </button>
            <?php if ($edition !== null) : ?>
                <a class="button button--ghost" href="/administration/catalogue/categories">Annuler</a>
            <?php endif; ?>
        </div>
    </section>
</form>

<?php if ($categories === []) : ?>
    <?= $view->include('components.empty', [
        'icon' => 'torrent',
        'title' => 'Aucune catégorie',
        'text' => 'Créez la première pour ouvrir le catalogue.',
    ]) ?>
<?php else : ?>
    <div class="card table">
        <table>
            <thead>
            <tr>
                <th>Nom</th>
                <th>Slug</th>
                <th>Position</th>
                <th>État</th>
                <th>Torrents</th>
                <th>Groupes</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($categories as $category) : ?>
                <tr>
                    <td>
                        <?= e($category['name']) ?>
                        <?php if ($category['is_adult']) : ?><span class="badge badge--danger">Adult</span><?php endif; ?>
                    </td>
                    <td><code><?= e($category['slug']) ?></code></td>
                    <td><?= e((string) $category['position']) ?></td>
                    <td>
                        <?php if ($category['is_active']) : ?>
                            <span class="badge badge--success">Active</span>
                        <?php else : ?>
                            <span class="badge badge--neutral">Masquée</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e((string) $category['torrent_count']) ?></td>
                    <td><?= e((string) $category['group_count']) ?></td>
                    <td class="table__actions">
                        <a class="button button--ghost button--small"
                           href="/administration/catalogue/categories?modifier=<?= e((string) $category['id']) ?>">Modifier</a>
                        <form method="post"
                              action="/administration/catalogue/categories/<?= e((string) $category['id']) ?>/supprimer"
                              data-confirm="Supprimer « <?= e($category['name']) ?> » ?">
                            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                            <button class="button button--danger button--small" type="submit">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php $view->stop(); ?>
