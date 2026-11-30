<?php

declare(strict_types=1);

/**
 * Hub du catalogue : trois sections pour trois objets différents.
 *
 * @var AtlasTorrent\Core\View\View $view
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Catalogue</h1>
        <p class="page__subtitle">
            Ce que le site propose : catégories, attributs de classement et badges.
        </p>
    </div>
</header>

<div class="settings__grid">
    <a class="card settings__card" href="/administration/catalogue/categories">
        <h3 class="settings__section">Catégories</h3>
        <p>
            Les sections du catalogue (Films, Séries, Jeux vidéo…) : ordre,
            visibilité, publication réservée, contenu adulte.
        </p>
        <span class="button button--ghost button--small">Gérer</span>
    </a>

    <a class="card settings__card" href="/administration/catalogue/attributs">
        <h3 class="settings__section">Attributs</h3>
        <p>
            Groupes (Résolution, Source, Langue…) et valeurs (1080p, BluRay…)
            qui classent les torrents d'une catégorie.
        </p>
        <span class="button button--ghost button--small">Gérer</span>
    </a>

    <a class="card settings__card" href="/administration/catalogue/badges">
        <h3 class="settings__section">Badges</h3>
        <p>
            Les distinctions portées sur le profil : nom, critère automatique,
            palier, récompense en points.
        </p>
        <span class="button button--ghost button--small">Gérer</span>
    </a>
</div>
<?php $view->stop(); ?>
