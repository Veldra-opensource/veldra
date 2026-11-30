<?php

declare(strict_types=1);

/**
 * Paramètres du site, modifiables à chaud.
 *
 * Les champs portent le nom brut de la clé (résolu côté service) mais
 * affichent la description lisible de la base. Les groupes sont traduits
 * en français.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, array<int, array<string, mixed>>> $groups
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

// Les champs sont nommés `reglages[clé]` et non `clé` : PHP remplace les
// points par des tirets bas dans les noms de premier niveau, si bien que
// `site.invite_only` arrivait en `site_invite_only`. Aucun réglage n'était
// alors reconnu, et le formulaire n'enregistrait jamais rien.

// L'ordre compte autant que les intitulés : il va du plus général au plus
// technique. Le groupe « général » mélangeait l'identité du site, les
// inscriptions et la maintenance — trois sujets sans rapport, dont on ne
// trouvait aucun là où on le cherchait.
$groupLabels = [
    'identite' => 'Identité et affichage',
    'inscription' => 'Inscriptions et invitations',
    'maintenance' => 'Maintenance',
    'torrent' => 'Publication des torrents',
    'freeleech' => 'Freeleech',
    'evenement' => 'Événements d’upload',
    'user' => 'Membres',
    'bonus' => 'Points bonus et réputation',
    'shop' => 'Boutique',
    'swarm' => 'Essaims : sauvetage, alertes et historique',
    'diagnostic' => 'Diagnostic du catalogue',
];

// Un groupe apparu en base sans être décrit ici se retrouverait en tête sans
// intitulé lisible : il passe à la fin, sous son nom brut.
$groups = array_replace(array_intersect_key($groupLabels, $groups), $groups);
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Paramètres du site</h1>
        <p class="page__subtitle">Appliqués immédiatement, sans redéploiement.</p>
    </div>
</header>

<form class="form" method="post" action="/administration/parametres">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

    <?php foreach ($groups as $groupe => $settings) : ?>
        <section class="card settings__card">
            <h3 class="settings__section"><?= e($groupLabels[$groupe] ?? ucfirst($groupe)) ?></h3>

            <?php foreach ($settings as $setting) : ?>
                <?php
                $type = (string) $setting['type'];
                $key = (string) $setting['key'];
                $value = (string) $setting['value'];
                $description = (string) $setting['description'];
                $label = $description !== '' ? $description : $key;
                ?>
                <div class="field">
                    <label class="field__label" for="champ-<?= e($key) ?>">
                        <?= e($label) ?>
                    </label>

                    <?php if ($type === 'boolean') : ?>
                        <select class="field__input" id="champ-<?= e($key) ?>" name="reglages[<?= e($key) ?>]">
                            <option value="1"<?= $value === '1' ? ' selected' : '' ?>>Activé</option>
                            <option value="0"<?= $value !== '1' ? ' selected' : '' ?>>Désactivé</option>
                        </select>
                    <?php elseif ($type === 'integer') : ?>
                        <input class="field__input" id="champ-<?= e($key) ?>" type="number"
                               name="reglages[<?= e($key) ?>]" value="<?= e($value) ?>">
                    <?php else : ?>
                        <input class="field__input" id="champ-<?= e($key) ?>" type="text"
                               name="reglages[<?= e($key) ?>]" value="<?= e($value) ?>">
                    <?php endif; ?>

                    <p class="field__hint"><code><?= e($key) ?></code></p>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <div class="form__actions">
        <button class="button button--primary" type="submit">Enregistrer</button>
    </div>
</form>
<?php $view->stop(); ?>
