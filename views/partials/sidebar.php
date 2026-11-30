<?php

declare(strict_types=1);

/**
 * Navigation principale.
 *
 * Les entrées sont décrites par des données plutôt que recopiées en HTML :
 * ajouter un module se fait en une ligne, et l'état actif reste géré au même
 * endroit.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var callable(string): bool $can
 * @var string $active
 * @var int $messagesUnread
 */

$can ??= static fn (string $permission): bool => false;
$active ??= '';
$messagesUnread ??= 0;

// Sans compte, la navigation n'a rien à proposer : chacune de ses entrées
// renverrait vers la connexion. La topbar applique déjà la même garde.
if (($currentUser ?? null) === null) {
    return;
}

$sections = [
    'Navigation' => [
        ['id' => 'home', 'url' => '/', 'label' => 'Accueil', 'icon' => 'home', 'permission' => null],
        ['id' => 'torrents', 'url' => '/torrents', 'label' => 'Torrents', 'icon' => 'torrent', 'permission' => 'torrent.view'],
        ['id' => 'forum', 'url' => '/forum', 'label' => 'Forum', 'icon' => 'forum', 'permission' => 'forum.view'],
        ['id' => 'chat', 'control' => 'chat', 'label' => 'Chat', 'icon' => 'chat', 'permission' => null],
        ['id' => 'messages', 'url' => '/messages', 'label' => 'Messages', 'icon' => 'message', 'permission' => 'message.send', 'badge' => $messagesUnread],
    ],
    'Communauté' => [
        ['id' => 'favorites', 'url' => '/favoris', 'label' => 'Favoris', 'icon' => 'star', 'permission' => null],
        ['id' => 'rewards', 'url' => '/recompenses', 'label' => 'Récompenses', 'icon' => 'gift', 'permission' => null],
        ['id' => 'rankings', 'url' => '/classements', 'label' => 'Classements', 'icon' => 'trophy', 'permission' => null],
        ['id' => 'teams', 'url' => '/teams', 'label' => 'Teams', 'icon' => 'users', 'permission' => 'team.view'],
        ['id' => 'requests', 'url' => '/demandes', 'label' => 'Demandes', 'icon' => 'target', 'permission' => null],
    ],
    'Compte' => [
        ['id' => 'dashboard', 'url' => '/tableau-de-bord', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'permission' => null],
        ['id' => 'settings', 'url' => '/parametres', 'label' => 'Paramètres', 'icon' => 'settings', 'permission' => null],
    ],
];
?>
<aside class="sidebar" data-sidebar data-sidebar-collapsible aria-label="Navigation principale">
    <div class="sidebar__head">
        <a class="sidebar__brand" href="/">
            <span class="sidebar__mark" aria-hidden="true"><svg class="brand-mark__glyph" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path class="brand-mark__v" d="M5.5 7 12 18l6.5-11"/><path class="brand-mark__spark" d="M12 3.2 13 5.6 15.4 6.6 13 7.6 12 10 11 7.6 8.6 6.6 11 5.6z"/></svg></span>
            <span class="sidebar__name"><?= e($siteName ?? 'Veldra') ?></span>
        </a>

        <button
            class="sidebar__collapse"
            type="button"
            data-sidebar-collapse
            aria-label="Réduire la barre latérale"
            aria-expanded="true"
            title="Réduire la barre latérale"
        >
            <?= $view->include('components.icon', ['name' => 'chevron', 'class' => 'sidebar__collapse-icon']) ?>
        </button>
    </div>

    <nav class="sidebar__nav">
        <?php foreach ($sections as $titre => $entrees) : ?>
            <?php
            // Le filtrage précède l'affichage du titre : une section dont
            // aucune entrée n'est accessible ne doit pas laisser son intitulé
            // seul, qui annoncerait un espace inexistant.
            $visibles = array_filter(
                $entrees,
                static function (array $entree) use ($can): bool {
                    if ($entree['permission'] !== null) {
                        return $can($entree['permission']);
                    }

                    if (isset($entree['any'])) {
                        foreach ($entree['any'] as $permission) {
                            if ($can($permission)) {
                                return true;
                            }
                        }

                        return false;
                    }

                    return true;
                },
            );
            ?>

            <?php if ($visibles === []) : ?>
                <?php continue; ?>
            <?php endif; ?>

            <p class="sidebar__section"><?= e($titre) ?></p>

            <?php foreach ($visibles as $entree) : ?>
                <?php if (($entree['control'] ?? null) === 'chat') : ?>
                    <button
                        class="sidebar__link sidebar__chat"
                        type="button"
                        data-chat-toggle
                        data-label="<?= e($entree['label']) ?>"
                        aria-label="Ouvrir le chat de la communauté"
                        aria-expanded="false"
                        aria-controls="global-chat-panel"
                    >
                        <?= $view->include('components.icon', ['name' => $entree['icon'], 'class' => 'sidebar__icon']) ?>
                        <span class="sidebar__link-text"><?= e($entree['label']) ?></span>
                        <span class="sidebar__tooltip" aria-hidden="true"><?= e($entree['label']) ?></span>
                    </button>
                <?php else : ?>
                <a
                    class="sidebar__link"
                    href="<?= e($entree['url']) ?>"
                    data-label="<?= e($entree['label']) ?>"
                    <?php if ($active === $entree['id']) : ?>aria-current="page"<?php endif; ?>
                >
                    <?= $view->include('components.icon', ['name' => $entree['icon'], 'class' => 'sidebar__icon']) ?>
                    <span class="sidebar__link-text"><?= e($entree['label']) ?></span>
                    <?php if (($entree['badge'] ?? 0) > 0) : ?>
                        <span class="sidebar__badge"><?= e($entree['badge']) ?></span>
                    <?php endif; ?>
                    <span class="sidebar__tooltip" aria-hidden="true"><?= e($entree['label']) ?></span>
                </a>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <?php // Séparé de la navigation : c'est un raccourci vers une tranche du
          // catalogue, pas une rubrique du site. Masquable depuis
          // l'administration, pour les sites qui n'en veulent pas. ?>
    <?php if (($gamesLink ?? false) && $can('torrent.view')) : ?>
        <div class="sidebar__extra">
            <a class="sidebar__link sidebar__link--extra" href="/mini-jeux" data-label="Jeux">
                <?= $view->include('components.icon', ['name' => 'gamepad', 'class' => 'sidebar__icon']) ?>
                <span class="sidebar__link-text">Jeux</span>
                <span class="sidebar__tooltip" aria-hidden="true">Jeux</span>
            </a>
        </div>
    <?php endif; ?>
</aside>
