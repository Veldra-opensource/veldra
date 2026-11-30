<?php

declare(strict_types=1);

/**
 * Navigation des réglages.
 *
 * Décrite par des données : ajouter une section se fait en une ligne, et
 * l'onglet actif reste géré au même endroit.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var callable(string): bool $can
 */

$can ??= static fn (string $permission): bool => false;

$onglets = [
    ['id' => 'profil', 'url' => '/parametres', 'label' => 'Profil', 'icon' => 'user'],
    ['id' => 'securite', 'url' => '/parametres/securite', 'label' => 'Sécurité', 'icon' => 'lock'],
    ['id' => 'acces', 'url' => '/parametres/acces', 'label' => 'Accès et API', 'icon' => 'lock'],
    ['id' => 'hit-and-run', 'url' => '/parametres/hit-and-run', 'label' => 'Hit & Run', 'icon' => 'clock'],
    ['id' => 'notifications', 'url' => '/parametres/notifications', 'label' => 'Notifications', 'icon' => 'bell'],
    ['id' => 'confidentialite', 'url' => '/parametres/confidentialite', 'label' => 'Confidentialité', 'icon' => 'settings'],
    ['id' => 'blocages', 'url' => '/parametres/blocages', 'label' => 'Membres bloqués', 'icon' => 'user-minus'],

    // Inviter relève du compte, pas de la communauté : c'est un crédit
    // personnel qu'on dépense, comme ses jetons d'API.
    ['id' => 'invitations', 'url' => '/parametres/invitations', 'label' => 'Invitations',
     'icon' => 'user-plus', 'permission' => 'user.invite'],
];

$onglets = array_filter(
    $onglets,
    static fn (array $onglet): bool => !isset($onglet['permission']) || $can($onglet['permission']),
);
?>
<nav class="settings-nav" aria-label="Sections des réglages">
    <?php foreach ($onglets as $onglet) : ?>
        <a
            class="settings-nav__link<?= $section === $onglet['id'] ? ' settings-nav__link--active' : '' ?>"
            href="<?= e($onglet['url']) ?>"
            <?php if ($section === $onglet['id']) : ?>aria-current="page"<?php endif; ?>
        >
            <?= $view->include('components.icon', ['name' => $onglet['icon'], 'class' => 'settings-nav__icon']) ?>
            <?= e($onglet['label']) ?>
        </a>
    <?php endforeach; ?>
</nav>
