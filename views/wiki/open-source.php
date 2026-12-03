<?php

declare(strict_types=1);

/**
 * Wiki — Open source.
 *
 * Trois projets, trois publics : le curieux lit le site, le membre installe
 * l'application mobile, l'uploader télécharge Veldra Upload. Un onglet par
 * projet évite de faire défiler les deux autres pour trouver le sien.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 * @var string $heading
 * @var string $intro
 * @var array<int, array<string, mixed>> $projects
 * @var string $defaultProject
 * @var string $githubAccount
 * @var string $license
 * @var string $securityUrl
 */

$view->extend('layouts.app');
$view->start('content');

ob_start();
?>
<section class="card settings__card os-hero">
    <p class="os-hero__eyebrow">
        <?= $view->include('components.icon', ['name' => 'code', 'class' => 'os-hero__eyebrow-icon']) ?>
        Code ouvert
    </p>
    <h3 class="os-hero__title">Veldra se lit, se vérifie et s'améliore à plusieurs.</h3>
    <p class="settings__note">
        Le site, l'application mobile et l'application PC sont publiés en entier
        sur GitHub. Chacun peut lire ce que fait réellement le code, vérifier nos
        promesses sur la vie privée, signaler un problème ou proposer une
        amélioration.
    </p>

    <ul class="os-hero__stats">
        <li class="os-hero__stat">
            <span class="os-hero__value"><?= count($projects) ?></span>
            <span class="os-hero__label">projets publics</span>
        </li>
        <li class="os-hero__stat">
            <span class="os-hero__value"><?= e($license) ?></span>
            <span class="os-hero__label">licence libre</span>
        </li>
        <li class="os-hero__stat">
            <span class="os-hero__value">0</span>
            <span class="os-hero__label">pisteur, publicité ou IP enregistrée</span>
        </li>
    </ul>

    <a class="button button--ghost os-hero__link" href="<?= e($githubAccount) ?>" target="_blank" rel="noopener noreferrer">
        <?= $view->include('components.icon', ['name' => 'external', 'class' => 'os-link-icon']) ?>
        Tous les dépôts sur GitHub
    </a>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Choisir un projet</h3>
    <p class="settings__note">
        Chaque onglet présente un projet : ce qu'il contient, comment l'installer
        et ce qu'il protège.
    </p>

    <div class="wiki-picker os-picker" role="tablist" aria-label="Projet open source">
        <?php foreach ($projects as $project) : ?>
            <button
                class="wiki-picker__item os-picker__item<?= $project['id'] === $defaultProject ? ' wiki-picker__item--active' : '' ?>"
                type="button"
                role="tab"
                id="onglet-<?= e($project['id']) ?>"
                aria-selected="<?= $project['id'] === $defaultProject ? 'true' : 'false' ?>"
                aria-controls="projet-<?= e($project['id']) ?>"
                data-tab="<?= e($project['id']) ?>">
                <span class="os-picker__icon">
                    <?= $view->include('components.icon', ['name' => $project['icon'], 'class' => 'os-picker__svg']) ?>
                </span>
                <span class="os-picker__text">
                    <span class="wiki-picker__name"><?= e($project['name']) ?></span>
                    <span class="wiki-picker__tagline"><?= e($project['tagline']) ?></span>
                </span>
            </button>
        <?php endforeach; ?>
    </div>
</section>

<?php foreach ($projects as $project) : ?>
    <?= $view->include('wiki.partials.open-source-project', [
        'project' => $project,
        'visible' => $project['id'] === $defaultProject,
    ]) ?>
<?php endforeach; ?>

<section class="card settings__card">
    <h3 class="settings__section">Participer</h3>
    <ul class="wiki-list">
        <li><strong>Un bug, une idée</strong> — ouvrez une issue sur le dépôt du projet concerné.</li>
        <li><strong>Une amélioration</strong> — proposez une pull request ; les tests doivent passer.</li>
        <li>
            <strong>Une faille de sécurité</strong> — jamais en public : utilisez le
            <a href="<?= e($securityUrl) ?>" target="_blank" rel="noopener noreferrer">signalement privé de GitHub</a>.
        </li>
    </ul>
    <p class="settings__note">
        Le moteur BitTorrent reste un service séparé, non publié : le site lui
        parle par une API interne protégée.
    </p>
</section>
<?php
$body = (string) ob_get_clean();

echo $view->include('wiki.partials.layout', [
    'heading' => $heading,
    'intro' => $intro,
    'section' => $section,
    'sections' => $sections,
    'body' => $body,
]);

$view->stop();
