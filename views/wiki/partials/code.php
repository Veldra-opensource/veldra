<?php

declare(strict_types=1);

/**
 * Bloc de code avec bouton de copie.
 *
 * Un script se copie, il ne se retape pas : une commande réseau recopiée à la
 * main est une commande à moitié juste. Le bouton est posé ici plutôt que
 * dans chaque page, pour que tous les blocs se comportent pareil.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $code Contenu brut, échappé à l'affichage.
 * @var string|null $language Étiquette affichée (bash, powershell…).
 * @var string|null $label Nom accessible du bouton de copie.
 */

$language ??= 'bash';
$label ??= 'ce script';
?>
<div class="wiki-code" data-copy-block>
    <div class="wiki-code__bar">
        <span class="wiki-code__lang"><?= e($language) ?></span>
        <button
            class="wiki-code__copy"
            type="button"
            data-copy
            data-copied-label="Copié"
            aria-label="Copier <?= e($label) ?>">
            <?= $view->include('components.icon', ['name' => 'file-text', 'class' => 'wiki-code__copy-icon']) ?>
            <span class="wiki-code__copy-text">Copier</span>
        </button>
    </div>
    <pre class="wiki-code__pre"><code data-copy-source><?= e($code) ?></code></pre>
</div>
