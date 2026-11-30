<?php

declare(strict_types=1);

/**
 * Valeur sensible : masquée, révélable, copiable.
 *
 * Le masquage est fait côté serveur — la valeur réelle est bien dans le
 * document, mais l'affichage par défaut évite qu'elle traîne à l'écran, dans
 * une capture ou par-dessus l'épaule.
 *
 * Ce n'est pas une protection contre quelqu'un qui inspecte la page : celui-là
 * est déjà dans la session. C'est une protection contre l'exposition passive.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $value
 * @var string $label
 * @var bool $revealed Vrai pour ce qui n'a pas à être caché (une URL publique).
 * @var string|null $secretPart Fragment à masquer dans une valeur par ailleurs
 *                             affichable — la clé au milieu d'une URL, par
 *                             exemple. Le reste de la valeur reste lisible.
 */

$revealed ??= false;
$secretPart ??= null;

// Valeur montrée par défaut : identique à la vraie, sauf si un fragment doit
// être caviardé. Le champ porte alors la version masquée, et la vraie voyage
// dans un attribut que seuls « Afficher » et « Copier » consultent.
$displayed = $secretPart !== null && $secretPart !== ''
    ? str_replace($secretPart, str_repeat('•', 12), $value)
    : $value;
$id = 'secret-' . substr(hash('xxh128', $label . $value), 0, 8);
?>
<div class="secret" data-component="secret">
    <label class="secret__label" for="<?= e($id) ?>"><?= e($label) ?></label>

    <div class="secret__row">
        <input
            class="secret__value"
            id="<?= e($id) ?>"
            type="<?= $revealed ? 'text' : 'password' ?>"
            value="<?= e($displayed) ?>"
            readonly
            data-secret-value
            <?php if ($displayed !== $value) : ?>
                data-secret-masked="<?= e($displayed) ?>"
                data-secret-full="<?= e($value) ?>"
            <?php endif; ?>
        >

        <?php if (!$revealed || $displayed !== $value) : ?>
            <button class="button button--ghost button--small" type="button"
                    data-secret-toggle aria-pressed="false">Afficher</button>
        <?php endif; ?>

        <button class="button button--ghost button--small" type="button" data-secret-copy>Copier</button>
    </div>
</div>
