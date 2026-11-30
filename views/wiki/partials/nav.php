<?php

declare(strict_types=1);

/**
 * Sommaire du wiki.
 *
 * Décrit par les données que fournit le contrôleur : ajouter une section ne
 * demande pas de toucher à ce fichier.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 */
?>
<div class="wiki-nav">
    <?php // Un champ de filtre sur une seule entrée n'aurait rien à filtrer. ?>
    <?php if (count($sections) > 1) : ?>
    <label class="wiki-search">
        <span class="wiki-search__label">Rechercher dans le wiki</span>
        <input
            class="wiki-search__input"
            type="search"
            placeholder="ratio, freeleech, Sonarr…"
            autocomplete="off"
            data-wiki-search>
    </label>
    <?php endif; ?>

    <nav class="settings-nav" aria-label="Sections du wiki">
        <?php foreach ($sections as $id => $entree) : ?>
            <a
                class="settings-nav__link<?= $section === $id ? ' settings-nav__link--active' : '' ?>"
                href="/wiki/<?= e($id) ?>"
                data-wiki-entry="<?= e(mb_strtolower($entree['title'] . ' ' . $entree['intro'])) ?>"
                <?php if ($section === $id) : ?>aria-current="page"<?php endif; ?>
            >
                <?= $view->include('components.icon', ['name' => $entree['icon'], 'class' => 'settings-nav__icon']) ?>
                <?= e($entree['title']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (count($sections) > 1) : ?>
        <p class="wiki-search__empty" data-wiki-search-empty hidden>
            Aucune section ne correspond.
        </p>
    <?php endif; ?>

    <?php
    // Sous le sommaire plutôt qu'en tête de page : c'est l'étape suivante
    // une fois la lecture faite, pas ce qu'on lit en premier.
    ?>
    <?php if (($currentUser ?? null) === null) : ?>
        <a class="button button--primary button--block wiki-nav__login" href="/connexion">
            Se connecter
        </a>
    <?php endif; ?>
</div>
