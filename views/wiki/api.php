<?php

declare(strict_types=1);

/**
 * Wiki — Aide API.
 *
 * Un logiciel se choisit d'abord, la marche à suivre se déroule ensuite :
 * afficher les huit clients d'un coup ferait huit tutoriels sur une page, et
 * personne n'y trouverait le sien. Les URLs sont bâties depuis l'adresse
 * configurée du site : recopiées à la main dans la documentation, elles
 * pointeraient sur l'environnement de celui qui les a écrites.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 * @var string $heading
 * @var string $intro
 * @var string $baseUrl
 * @var string $siteName
 * @var array<int, array<string, mixed>> $clients
 * @var string $defaultClient
 * @var array<int, array{code: string, libelle: string, usage: string}> $categories
 */

$view->extend('layouts.app');
$view->start('content');

/** Points d'entrée REST, décrits une fois et rendus en tableau. */
$endpoints = [
    ['GET', '/api/v1/moi', 'Votre compte : ratio, cumuls, ancienneté.'],
    ['GET', '/api/v1/derniers', 'Les dernières publications.'],
    ['GET', '/api/v1/categories', 'Les catégories du catalogue.'],
    ['GET', '/api/v1/torrents', 'Recherche dans le catalogue.'],
    ['GET', '/api/v1/torrents/{id}', 'Une fiche complète.'],
    ['GET', '/api/v1/torrents/{id}/fichier', 'Le .torrent, avec votre passkey.'],
    ['GET', '/api/v1/torznab', 'Indexeur Torznab (Radarr, Sonarr, Prowlarr).'],
];

/** Libellés et couleurs des statuts du catalogue. */
$statuts = [
    'conseille' => ['badge' => 'badge--success', 'label' => 'Conseillé'],
    'direct' => ['badge' => 'badge--info', 'label' => 'Branchement direct'],
    'fichier' => ['badge' => 'badge--success', 'label' => 'Fichier prêt à l’emploi'],
    'inadapte' => ['badge' => 'badge--warning', 'label' => 'Ne convient pas'],
];

ob_start();
?>
<section class="card settings__card">
    <h3 class="settings__section">1. Créer un jeton</h3>
    <p class="settings__note">
        L'API ne connaît pas les sessions du navigateur : chaque appel porte un
        jeton personnel. Un jeton vaut votre compte — il télécharge en votre nom
        et engage votre ratio.
    </p>
    <ol class="wiki-steps">
        <li>Ouvrir <a href="/parametres/acces">Réglages → Accès et API</a>.</li>
        <li>Nommer le jeton d'après son usage : « Radarr », « Sonarr », « script maison ».</li>
        <li>Copier la valeur affichée — elle n'est montrée qu'une seule fois.</li>
    </ol>
    <p class="settings__note">
        Un jeton compromis se révoque depuis la même page, sans toucher aux
        autres. C'est la raison d'en créer un par outil plutôt qu'un pour tout.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">2. Choisir votre logiciel</h3>
    <p class="settings__note">
        Chaque onglet déroule la marche à suivre complète pour un logiciel. Le
        jeton créé à l'étape 1 sert partout.
    </p>

    <div class="wiki-picker" role="tablist" aria-label="Logiciel à brancher">
        <?php foreach ($clients as $client) : ?>
            <button
                class="wiki-picker__item<?= $client['id'] === $defaultClient ? ' wiki-picker__item--active' : '' ?>"
                type="button"
                role="tab"
                aria-selected="<?= $client['id'] === $defaultClient ? 'true' : 'false' ?>"
                aria-controls="api-<?= e($client['id']) ?>"
                data-tab="<?= e($client['id']) ?>">
                <span class="wiki-picker__name"><?= e($client['name']) ?></span>
                <span class="wiki-picker__tagline"><?= e($client['tagline']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</section>

<?php foreach ($clients as $client) : ?>
    <div
        class="wiki-panel"
        id="api-<?= e($client['id']) ?>"
        role="tabpanel"
        data-panel="<?= e($client['id']) ?>"
        <?= $client['id'] === $defaultClient ? '' : 'hidden' ?>>

        <section class="card settings__card">
            <h3 class="settings__section">
                <?= e($client['name']) ?>
                <span class="badge <?= e($statuts[$client['statut']]['badge']) ?>"><?= e($statuts[$client['statut']]['label']) ?></span>
            </h3>
            <p class="settings__note"><?= $client['resume'] ?></p>

            <?php if (($client['file'] ?? null) !== null) : ?>
                <h4 class="wiki-subsection">Le fichier prêt à l’emploi</h4>
                <p class="settings__note">
                    <a class="wiki-download" href="<?= e($client['file']['url']) ?>" download="<?= e($client['file']['nom']) ?>">
                        Télécharger <?= e($client['file']['nom']) ?>
                    </a>
                    — généré avec l’adresse de ce site, sans aucun secret.
                </p>
            <?php endif; ?>

            <?php foreach ($client['steps'] as $step) : ?>
                <h4 class="wiki-subsection"><?= e($step['titre']) ?></h4>
                <ol class="wiki-steps">
                    <?php foreach ($step['gestes'] as $geste) : ?>
                        <li><?= $geste ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endforeach; ?>

            <?php if ($client['fields'] !== []) : ?>
                <h4 class="wiki-subsection">Les valeurs à recopier</h4>
                <dl class="wiki-facts">
                    <?php foreach ($client['fields'] as $field) : ?>
                        <div class="wiki-facts__row">
                            <dt><?= e($field['champ']) ?></dt>
                            <dd>
                                <code><?= e($field['valeur']) ?></code>
                                <?php if ($field['note'] !== '') : ?>
                                    <span class="wiki-facts__note"><?= $field['note'] ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>

            <?php if ($client['notes'] !== []) : ?>
                <h4 class="wiki-subsection">Une fois que ça marche</h4>
                <ul class="wiki-list">
                    <?php foreach ($client['notes'] as $note) : ?>
                        <li><?= $note ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
<?php endforeach; ?>

<section class="card settings__card">
    <h3 class="settings__section">Interroger l'API soi-même</h3>
    <p class="settings__note">
        Le jeton se passe dans l'en-tête <code>Authorization</code>, ou dans
        <code>?apikey=</code> pour Torznab — Radarr et Sonarr ne savent pas
        envoyer d'en-tête.
    </p>

    <?= $view->include('wiki.partials.code', [
        'code' => "# Votre compte\ncurl -H 'Authorization: Bearer VOTRE_JETON' \\\n  "
            . $baseUrl . "/api/v1/moi\n\n"
            . "# Les dernières publications\ncurl -H 'Authorization: Bearer VOTRE_JETON' \\\n  "
            . $baseUrl . "/api/v1/derniers\n\n"
            . "# Recherche Torznab (la clé passe dans l'URL)\ncurl '"
            . $baseUrl . "/api/v1/torznab?t=search&q=matrix&apikey=VOTRE_JETON'\n\n"
            . "# Capacités de l'indexeur\ncurl '"
            . $baseUrl . "/api/v1/torznab?t=caps&apikey=VOTRE_JETON'",
        'language' => 'bash',
        'label' => 'les exemples curl',
    ]) ?>

    <h4 class="wiki-subsection">Points d'entrée</h4>
    <div class="wiki-table-wrap">
        <table class="wiki-table">
            <thead>
                <tr><th>Méthode</th><th>Chemin</th><th>Rôle</th></tr>
            </thead>
            <tbody>
                <?php foreach ($endpoints as [$methode, $chemin, $role]) : ?>
                    <tr>
                        <td><span class="badge badge--neutral"><?= e($methode) ?></span></td>
                        <td><code><?= e($chemin) ?></code></td>
                        <td><?= e($role) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Paramètres Torznab</h3>
    <div class="wiki-table-wrap">
        <table class="wiki-table">
            <thead>
                <tr><th>Paramètre</th><th>Exemple</th><th>Rôle</th></tr>
            </thead>
            <tbody>
                <tr><td><code>t</code></td><td><code>caps</code>, <code>search</code>, <code>movie</code>, <code>tvsearch</code>, <code>music</code>, <code>book</code></td><td>Type d'appel</td></tr>
                <tr><td><code>q</code></td><td><code>matrix</code></td><td>Recherche par titre</td></tr>
                <tr><td><code>cat</code></td><td><code>2000,5000</code></td><td>Catégories Newznab</td></tr>
                <tr><td><code>imdbid</code></td><td><code>tt0133093</code></td><td>Recherche exacte par IMDB</td></tr>
                <tr><td><code>tmdbid</code></td><td><code>603</code></td><td>Recherche exacte par TMDB</td></tr>
                <tr><td><code>tvdbid</code></td><td><code>81189</code></td><td>Recherche exacte par TVDB</td></tr>
                <tr><td><code>season</code> / <code>ep</code></td><td><code>2</code> / <code>5</code></td><td>Saison et épisode</td></tr>
                <tr><td><code>limit</code> / <code>offset</code></td><td><code>50</code> / <code>0</code></td><td>Pagination (100 au maximum)</td></tr>
            </tbody>
        </table>
    </div>
    <p class="settings__note">
        Un appel sans aucun critère renvoie les dernières publications : c'est
        la synchronisation RSS.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Catégories Newznab</h3>
    <p class="settings__note">
        Les codes à cocher dans les logiciels, selon ce que vous cherchez.
    </p>
    <div class="wiki-table-wrap">
        <table class="wiki-table">
            <thead>
                <tr><th>Code</th><th>Contenu</th><th>Usage</th></tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $categorie) : ?>
                    <tr>
                        <td><code><?= e($categorie['code']) ?></code></td>
                        <td><?= e($categorie['libelle']) ?></td>
                        <td><?= e($categorie['usage']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Limites et bons usages</h3>
    <ul class="wiki-list">
        <li><strong>120 appels par minute</strong> et par jeton. Au-delà, le site répond 429.</li>
        <li><strong>Ne partagez jamais un jeton.</strong> Il porte votre passkey : tout ce qu'il télécharge compte sur votre ratio.</li>
        <li><strong>Un jeton par outil</strong>, pour pouvoir en révoquer un sans casser les autres.</li>
        <li><strong>Le filtre adulte de votre compte s'applique à l'API</strong> : si vous masquez ce contenu sur le site, il n'apparaît pas non plus dans vos résultats.</li>
        <li><strong>Ne réglez pas vos clients plus vite que le quart d'heure</strong> : la synchronisation RSS n'est rafraîchie qu'à la minute.</li>
    </ul>
</section>
<?php
$body = ob_get_clean();

echo $view->include('wiki.partials.layout', [
    'heading' => $heading,
    'intro' => $intro,
    'section' => $section,
    'sections' => $sections,
    'body' => $body,
]);

$view->stop();
?>

<?php $view->start('scripts'); ?>
<?php $wikiVersion = filemtime(__DIR__ . '/../../public/assets/js/wiki.js'); ?>
<script src="/assets/js/wiki.js?v=<?= (int) $wikiVersion ?>" type="module"></script>
<?php $view->stop(); ?>