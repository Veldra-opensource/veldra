<?php

declare(strict_types=1);

/**
 * Réglages — groupe de préférences (notifications, affichage, confidentialité).
 *
 * Une seule vue pour les trois sections : elles n'ont pas de structure propre,
 * seul le catalogue change. En écrire trois presque identiques aurait garanti
 * qu'elles divergent.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $group
 * @var string $heading
 * @var string $intro
 * @var array<string, array<string, mixed>> $definitions
 * @var array<string, array<string, array<string, mixed>>>|null $groupes
 * @var array<string, string> $titresGroupes
 * @var array<string, string> $values
 * @var string $section
 * @var string $csrfToken
 */

$view->extend('layouts.app');
$view->start('content');

/** Libellés des valeurs, pour ne pas afficher de clé technique. */
$choix = [
    'privacy.messages_from' => ['all' => 'Tous les membres', 'none' => 'Personne'],
    'display.theme' => ['auto' => 'Suivre le système', 'dark' => 'Sombre', 'light' => 'Clair'],
];

$champ = static fn (string $key): string => str_replace('.', '_', $key);

ob_start();
?>
<section class="card settings__card">
    <form class="form" method="post" action="/parametres/preferences">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="group" value="<?= e($group) ?>">

        <?php
        // Rangées par domaine quand il y en a — sinon la liste à plat.
        $sections = $groupes ?? ['' => $definitions];
        ?>
        <?php foreach ($sections as $nomGroupe => $bloc) : ?>
            <?php if ($nomGroupe !== '') : ?>
                <h4 class="settings__subsection"><?= e($titresGroupes[$nomGroupe] ?? $nomGroupe) ?></h4>
            <?php endif; ?>

        <?php foreach ($bloc as $key => $definition) : ?>
            <?php $nom = $champ($key); ?>

            <?php if ($definition['type'] === 'bool') : ?>
                <div class="field field--checkbox settings__toggle">
                    <input
                        class="field__checkbox"
                        type="checkbox"
                        id="<?= e($nom) ?>"
                        name="<?= e($nom) ?>"
                        value="1"
                        <?= ($values[$key] ?? '0') === '1' ? 'checked' : '' ?>
                    >
                    <label class="field__label" for="<?= e($nom) ?>"><?= e($definition['label']) ?></label>
                </div>
            <?php else : ?>
                <div class="field">
                    <label class="field__label" for="<?= e($nom) ?>"><?= e($definition['label']) ?></label>
                    <select class="field__input" id="<?= e($nom) ?>" name="<?= e($nom) ?>">
                        <?php foreach ($definition['options'] as $option) : ?>
                            <option value="<?= e($option) ?>" <?= ($values[$key] ?? '') === $option ? 'selected' : '' ?>>
                                <?= e($choix[$key][$option] ?? $option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php endforeach; ?>

        <?php // Préférences push : dans le même formulaire que les notifications
              // pour qu'elles soient soumises ensemble. Le bouton d'abonnement
              // navigateur est hors formulaire (plus bas). ?>
        <?php if ($group === 'notifications' && isset($pushDefinitions)) : ?>
            <h4 class="settings__subsection">Notifications push</h4>

            <p class="settings__note">
                Activez l'abonnement de votre navigateur (bouton ci-dessous),
                puis choisissez ce qui doit être poussé sur vos appareils.
            </p>

            <?php foreach ($pushDefinitions as $pushKey => $pushDef) : ?>
                <?php $pushNom = $champ($pushKey); ?>
                <div class="field field--checkbox settings__toggle">
                    <input
                        class="field__checkbox"
                        type="checkbox"
                        id="<?= e($pushNom) ?>"
                        name="<?= e($pushNom) ?>"
                        value="1"
                        <?= (($pushValues[$pushKey] ?? '0') === '1') ? 'checked' : '' ?>
                    >
                    <label class="field__label" for="<?= e($pushNom) ?>"><?= e($pushDef['label']) ?></label>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="form-actions">
            <button class="button button--primary" type="submit">Enregistrer</button>
        </div>
    </form>
</section>

<?php if ($group === 'privacy') : ?>
    <section class="card settings__card">
        <h3 class="settings__section">Ce que le site n’enregistre pas</h3>

        <ul class="settings__list">
            <li>Aucune adresse IP conservée.</li>
            <li>Aucun historique de navigation ni de recherche.</li>
            <li>Aucun torrent consulté enregistré.</li>
            <li>Aucun traceur publicitaire ni service tiers.</li>
        </ul>

        <p class="settings__note">
            Seuls sont conservés les compteurs nécessaires au ratio et au trust
            score : volumes échangés, temps de partage, ancienneté.
        </p>
    </section>
<?php endif; ?>

<?php // Bouton d'abonnement push du navigateur : hors formulaire car il
      // déclenche une inscription navigateur (service worker), pas une
      // préférence serveur. Les préférences par domaine sont déjà dans le
      // formulaire ci-dessus. ?>
<?php if ($group === 'notifications') : ?>
    <section class="card settings__card">
        <h3 class="settings__section">Abonnement de l'appareil</h3>
        <p class="settings__note">
            Activez ou désactivez les notifications push sur cet appareil.
            Les préférences par type sont réglées dans le formulaire ci-dessus.
        </p>
        <div class="form-actions push-actions">
            <button class="button button--ghost" type="button" data-push-subscribe>
                <?= $view->include('components.icon', ['name' => 'bell', 'class' => 'button__icon']) ?>
                Activer sur cet appareil
            </button>
            <button class="button button--ghost" type="button" data-push-unsubscribe hidden>
                <?= $view->include('components.icon', ['name' => 'bell-off', 'class' => 'button__icon']) ?>
                Désactiver sur cet appareil
            </button>
        </div>
    </section>
<?php endif; ?>
<?php
echo $view->include('settings.partials.layout', [
    'heading' => $heading,
    'intro' => $intro,
    'section' => $section,
    'body' => ob_get_clean(),
]);

$view->stop();
