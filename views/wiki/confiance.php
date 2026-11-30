<?php

declare(strict_types=1);

/**
 * Wiki — Confiance et sanctions.
 *
 * Les libellés des niveaux viennent d'AdminUserService, seule source qui fasse
 * autorité : le staff et le membre lisent ainsi la même échelle.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 * @var string $heading
 * @var string $intro
 * @var array<string, int|float|bool|string> $facts
 * @var array<int, string> $levels
 */

$view->extend('layouts.app');
$view->start('content');

/** Ce que chaque niveau change concrètement (ANTI_ABUSE.md). */
$effets = [
    0 => 'Accès complet à tout le site.',
    1 => 'Rien de visible pour vous. Le compte est simplement suivi de plus près.',
    2 => 'Limitations légères : publication, invitations, bonus et certaines fonctions communautaires.',
    3 => 'Le téléchargement est coupé et le catalogue devient invisible. Le forum reste ouvert.',
    4 => 'Ni publication, ni téléchargement, ni invitation. Les fonctions communautaires sont réduites.',
    5 => 'Accès au profil, aux messages du staff et à la demande de réhabilitation.',
];

ob_start();
?>
<section class="card settings__card">
    <h3 class="settings__section">Le principe : aucun bannissement</h3>
    <p class="settings__note">
        Le site ne supprime pas les comptes automatiquement. Il applique des
        restrictions <strong>progressives et réversibles</strong>, et laisse
        toujours une voie de retour. Un compte restreint reste un compte : vous
        gardez votre profil, votre historique et vos messages.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Le score de confiance</h3>
    <p class="settings__note">
        Chaque compte porte un score interne, de 0 à 1000. Il
        <strong>n'est jamais affiché publiquement</strong>, ni à vous ni aux
        autres membres : c'est un outil de modération, pas un classement.
    </p>

    <h4 class="wiki-subsection">Ce qui le fait monter</h4>
    <ul class="wiki-list">
        <li><strong>Le seed</strong> — durée, régularité, et disponibilité réelle des fichiers.</li>
        <li><strong>Les torrents rares</strong> — maintenir en vie ce que personne d'autre ne partage.</li>
        <li><strong>L'ancienneté</strong> — un compte ancien au comportement propre bénéficie d'une tolérance plus large.</li>
        <li><strong>La participation</strong> — forum, réputation, événements, badges obtenus.</li>
        <li><strong>Les dons</strong> — reconnaissance et badges, mais aucun pouvoir ni aucune immunité.</li>
    </ul>

    <h4 class="wiki-subsection">Ce qui le fait descendre</h4>
    <ul class="wiki-list">
        <li>Ratio gonflé artificiellement.</li>
        <li>Comptes multiples.</li>
        <li>Automatisation interdite et comportement de bot.</li>
        <li>Abus répété d'une fonction du site.</li>
    </ul>

    <p class="settings__note">
        Un point mérite d'être dit clairement : <strong>un don ne protège de
        rien</strong>. Un membre qui triche reste soumis aux mêmes règles que
        les autres.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Les six niveaux de restriction</h3>
    <p class="settings__note">
        Un niveau se pose, se lève et se descend. Rien ici n'est un aller simple.
    </p>

    <div class="wiki-table-wrap">
        <table class="wiki-table">
            <thead>
                <tr><th>Niveau</th><th>Nom</th><th>Ce que ça change</th></tr>
            </thead>
            <tbody>
                <?php foreach ($levels as $niveau => $nom) : ?>
                    <tr>
                        <td><strong><?= e($niveau) ?></strong></td>
                        <td><?= e($nom) ?></td>
                        <td><?= e($effets[$niveau] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Les interdictions par module</h3>
    <p class="settings__note">
        Entre le compte normal et les niveaux globaux, il existe un
        intermédiaire : un membre qui dégrade <em>une seule</em> activité peut
        être coupé de celle-là uniquement. Quelqu'un pénible sur le forum peut
        en être écarté sans perdre le téléchargement, la messagerie ou les jeux.
    </p>
    <p class="settings__note">
        C'est volontairement moins brutal qu'une restriction de compte : la
        sanction vise le comportement, pas la personne.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Comment on revient</h3>
    <ul class="wiki-steps">
        <li>Les infractions Hit &amp; Run <strong>expirent au bout de <?= e($facts['decay_days']) ?> jours</strong> et cessent alors de compter.</li>
        <li>Un ratio remonté au-dessus de <?= e($facts['min_ratio_download']) ?> rétablit le téléchargement automatiquement.</li>
        <li>Le temps de seed et la régularité font remonter le score de confiance sans démarche particulière.</li>
        <li>À partir du niveau 5, une <strong>demande de réhabilitation</strong> peut être adressée au staff.</li>
    </ul>
    <p class="settings__note">
        En cas de doute sur une sanction, écrivez au staff via
        <a href="/contacter-le-staff">Contacter le staff</a> plutôt que d'ouvrir
        un second compte : le multi-compte est précisément l'un des
        comportements qui font chuter le score.
    </p>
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
