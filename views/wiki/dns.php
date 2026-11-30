<?php

declare(strict_types=1);

/**
 * Wiki — Aide DNS.
 *
 * Un résolveur se choisit d'abord, les scripts se règlent ensuite : afficher
 * les quatre fournisseurs × cinq systèmes d'un coup ferait vingt blocs de
 * code sur une page, et personne n'y trouverait le sien.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 * @var string $heading
 * @var string $intro
 * @var array<int, array<string, mixed>> $providers
 * @var string $defaultProvider
 */

$view->extend('layouts.app');
$view->start('content');

ob_start();
?>
<section class="card settings__card">
    <h3 class="settings__section">À quoi sert un changement de DNS</h3>
    <p class="settings__note">
        Le résolveur DNS traduit les noms de domaine en adresses. Par défaut,
        c'est celui de votre fournisseur d'accès. En changer relève d'un réglage
        réseau ordinaire, et se défait aussi vite qu'il s'applique.
    </p>
    <ul class="wiki-list">
        <li><strong>Vitesse</strong> — un résolveur proche répond en quelques millisecondes au lieu de plusieurs dizaines.</li>
        <li><strong>Vie privée</strong> — certains résolveurs s'engagent à ne pas conserver les requêtes, et les chiffrent (DoT, DoH).</li>
        <li><strong>Filtrage</strong> — publicités, traqueurs ou domaines malveillants peuvent être écartés pour tout l'appareil.</li>
        <li><strong>Fiabilité</strong> — un résolveur qui répond mal donne l'impression que « le site est en panne » alors qu'il ne l'est pas.</li>
    </ul>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Choisir un résolveur</h3>
    <p class="settings__note">
        Aucun de ces services n'appartient au site. Les scripts plus bas
        s'adaptent à celui que vous sélectionnez ici.
    </p>

    <div class="wiki-picker" role="tablist" aria-label="Résolveur DNS">
        <?php foreach ($providers as $provider) : ?>
            <button
                class="wiki-picker__item<?= $provider['id'] === $defaultProvider ? ' wiki-picker__item--active' : '' ?>"
                type="button"
                role="tab"
                aria-selected="<?= $provider['id'] === $defaultProvider ? 'true' : 'false' ?>"
                aria-controls="dns-<?= e($provider['id']) ?>"
                data-tab="<?= e($provider['id']) ?>">
                <span class="wiki-picker__name"><?= e($provider['name']) ?></span>
                <span class="wiki-picker__tagline"><?= e($provider['tagline']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</section>

<?php foreach ($providers as $provider) : ?>
    <div
        class="wiki-panel"
        id="dns-<?= e($provider['id']) ?>"
        role="tabpanel"
        data-panel="<?= e($provider['id']) ?>"
        <?= $provider['id'] === $defaultProvider ? '' : 'hidden' ?>>

        <section class="card settings__card">
            <h3 class="settings__section"><?= e($provider['name']) ?></h3>
            <p class="settings__note"><?= e($provider['notes']) ?></p>

            <dl class="wiki-facts">
                <div class="wiki-facts__row">
                    <dt>IPv4</dt>
                    <dd><code><?= e(implode('   ', $provider['ipv4'])) ?></code></dd>
                </div>
                <div class="wiki-facts__row">
                    <dt>IPv6</dt>
                    <dd><code><?= e(implode('   ', $provider['ipv6'])) ?></code></dd>
                </div>
                <div class="wiki-facts__row">
                    <dt>DNS-over-HTTPS</dt>
                    <dd><code><?= e($provider['doh']) ?></code></dd>
                </div>
                <div class="wiki-facts__row">
                    <dt>Nom d'hôte (mobile)</dt>
                    <dd><code><?= e($provider['hostname']) ?></code></dd>
                </div>
            </dl>
        </section>

        <?php foreach ($provider['scripts'] as $script) : ?>
            <section class="card settings__card">
                <h3 class="settings__section"><?= e($script['label']) ?></h3>
                <p class="settings__note"><?= e($script['intro']) ?></p>

                <?= $view->include('wiki.partials.code', [
                    'code' => $script['code'],
                    'language' => $script['language'],
                    'label' => 'le script ' . $script['label'],
                ]) ?>

                <p class="wiki-revert">
                    <strong>Revenir en arrière</strong>
                    <code><?= e($script['revert']) ?></code>
                </p>
            </section>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

<section class="card settings__card">
    <h3 class="settings__section">Vérifier que le changement a pris</h3>
    <p class="settings__note">
        La commande doit renvoyer l'adresse du résolveur choisi, pas celle de
        votre box.
    </p>

    <?= $view->include('wiki.partials.code', [
        'code' => "# Linux et macOS\ndig +short whoami.akamai.net @1.1.1.1\nresolvectl status | grep 'DNS Servers'"
            . "\n\n# Windows (PowerShell)\nGet-DnsClientServerAddress -AddressFamily IPv4 | Format-Table -AutoSize",
        'language' => 'bash',
        'label' => 'les commandes de vérification',
    ]) ?>

    <p class="settings__note">
        Si rien ne change, le réglage est souvent imposé par la box : il faut
        alors le poser sur le routeur lui-même, dans la section DHCP ou DNS de
        son interface d'administration.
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
?>

<?php $view->start('scripts'); ?>
<?php $wikiVersion = filemtime(__DIR__ . '/../../public/assets/js/wiki.js'); ?>
<script src="/assets/js/wiki.js?v=<?= (int) $wikiVersion ?>" type="module"></script>
<?php $view->stop(); ?>
