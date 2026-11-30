<?php

declare(strict_types=1);

/**
 * Wiki — Vie privée.
 *
 * La politique Zero Log est une promesse vérifiable : la page dit ce que le
 * site enregistre, et surtout ce qu'il ne peut pas produire même si on le lui
 * demandait.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $section
 * @var array<string, array{title: string, intro: string, icon: string}> $sections
 * @var string $heading
 * @var string $intro
 */

$view->extend('layouts.app');
$view->start('content');

ob_start();
?>
<section class="card settings__card settings__card--highlight">
    <h3 class="settings__section">Zero Log</h3>
    <p class="settings__note">
        Le site n'enregistre <strong>aucune adresse IP</strong>, aucun historique
        de navigation, aucune recherche, aucune liste des torrents que vous avez
        consultés. Ce ne sont pas des données protégées : elles n'existent pas.
        Personne ne peut les consulter, ni le staff, ni un administrateur, ni
        quiconque obtiendrait la base.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Ce qui n'est pas enregistré</h3>
    <ul class="wiki-list">
        <li>Votre adresse IP, à la connexion comme à la navigation.</li>
        <li>Les pages que vous ouvrez.</li>
        <li>Ce que vous cherchez.</li>
        <li>Les fiches de torrents que vous consultez.</li>
        <li>L'heure de vos visites, et leur fréquence.</li>
    </ul>
    <p class="settings__note">
        Aucun traqueur tiers non plus : pas d'analytique externe, pas de régie
        publicitaire, aucune ressource chargée depuis un autre domaine.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Ce qui l'est, et pourquoi</h3>
    <p class="settings__note">
        Un tracker privé ne peut pas fonctionner sans compteurs. Ceux-ci sont
        <strong>agrégés</strong> : ils disent des totaux, jamais une chronologie.
    </p>

    <div class="wiki-table-wrap">
        <table class="wiki-table">
            <thead>
                <tr><th>Donnée</th><th>Nécessaire à</th></tr>
            </thead>
            <tbody>
                <tr><td>Upload et download cumulés</td><td>Le ratio</td></tr>
                <tr><td>Temps de seed total</td><td>Les points bonus et le Hit &amp; Run</td></tr>
                <tr><td>Ancienneté du compte</td><td>Les niveaux et le score de confiance</td></tr>
                <tr><td>Ce que vous publiez et écrivez</td><td>Le catalogue et le forum</td></tr>
                <tr><td>Vos préférences</td><td>Afficher le site comme vous l'avez demandé</td></tr>
            </tbody>
        </table>
    </div>

    <p class="settings__note">
        La différence tient en une phrase : le site sait <em>combien</em> vous
        avez partagé, il ne sait pas <em>quoi</em> vous avez regardé.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Le tracker est un service séparé</h3>
    <p class="settings__note">
        Le moteur BitTorrent tourne à part, avec sa propre base. Il a besoin de
        l'adresse des pairs pour que les clients se trouvent entre eux — c'est le
        protocole qui l'exige, aucun tracker ne peut s'en passer. Ces adresses
        sont <strong>éphémères</strong> : elles expirent avec l'annonce et ne
        sont pas conservées en historique.
    </p>
    <p class="settings__note">
        Le site web n'a aucun accès à cette base, et le tracker aucun accès à
        celle du site. La séparation n'est pas une convention interne : ce sont
        deux services, deux bases, deux cycles de vie.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Les journaux techniques</h3>
    <p class="settings__note">
        Le site conserve des journaux d'erreurs — PHP, SQL, système. Ils servent
        à réparer ce qui casse. Par construction, ils ne contiennent
        <strong>ni pseudo, ni contenu utilisateur</strong> : une erreur y est
        décrite par sa cause technique, pas par la personne qui l'a rencontrée.
    </p>
</section>

<section class="card settings__card">
    <h3 class="settings__section">Ce que vous maîtrisez</h3>
    <ul class="wiki-list">
        <li><strong>Qui peut vous écrire</strong> — tous les membres, ou personne.</li>
        <li><strong>Afficher ou masquer votre activité</strong> sur votre profil.</li>
        <li><strong>Bloquer un membre</strong>, dans les deux sens.</li>
        <li><strong>Publier sous une team</strong> sans afficher votre pseudo.</li>
        <li><strong>Masquer le contenu adulte</strong> — le réglage vaut aussi pour l'API et le flux RSS.</li>
        <li><strong>Supprimer votre compte</strong>, à tout moment.</li>
    </ul>
    <p class="settings__note">
        Tout se règle depuis
        <a href="/parametres/confidentialite">Réglages → Confidentialité</a>.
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
