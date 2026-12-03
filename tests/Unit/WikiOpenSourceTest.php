<?php

declare(strict_types=1);

use AtlasTorrent\Core\View\View;
use AtlasTorrent\Services\Wiki\OpenSourceCatalog;

/**
 * Page « Open source » du wiki : trois onglets, et aucun lien qui sorte du
 * compte GitHub public du projet.
 */
return static function (TestRunner $test): void {
    $test->suite('Wiki — Open source');

    $projets = OpenSourceCatalog::projects();
    $ids = array_column($projets, 'id');

    $test->same('trois projets : site, mobile, PC', ['site', 'mobile', 'pc'], $ids);
    $test->assert('l’onglet par défaut existe', in_array(OpenSourceCatalog::defaultId(), $ids, true));

    $liens = [OpenSourceCatalog::securityUrl()];

    foreach ($projets as $projet) {
        $liens[] = $projet['repo'];

        if ($projet['download'] !== null) {
            $liens[] = $projet['download'];
        }
    }

    foreach ($liens as $lien) {
        $test->assert(
            'lien sur le compte public : ' . $lien,
            str_starts_with($lien, OpenSourceCatalog::GITHUB_ACCOUNT . '/'),
        );
    }

    $texte = json_encode($projets, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $test->assert('aucune mention de l’ancien compte', stripos($texte, 'univers4craft') === false);
    $test->assert('aucune adresse IP', preg_match('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', $texte) === 0);
    $test->assert('aucun lien vers le tracker', stripos($texte, 'veldra-tracker') === false);

    $view = new View(dirname(__DIR__, 2) . '/views');
    $view->share('csrfToken', '');

    $html = $view->render('wiki.open-source', [
        'title' => 'Open source',
        'active' => 'wiki',
        'section' => 'open-source',
        'sections' => ['open-source' => ['title' => 'Open source', 'intro' => 'Intro', 'icon' => 'code']],
        'heading' => 'Open source',
        'intro' => 'Intro',
        'projects' => $projets,
        'defaultProject' => OpenSourceCatalog::defaultId(),
        'githubAccount' => OpenSourceCatalog::GITHUB_ACCOUNT,
        'license' => OpenSourceCatalog::LICENSE,
        'securityUrl' => OpenSourceCatalog::securityUrl(),
        'displayPreferences' => ['chatSize' => 'max'],
    ]);

    $test->same('trois onglets', 3, substr_count($html, 'role="tab"'));
    $test->same('trois panneaux', 3, substr_count($html, 'role="tabpanel"'));
    $test->same('un seul onglet actif', 1, substr_count($html, 'aria-selected="true"'));
    $test->assert('le panneau du site est ouvert', preg_match('/id="projet-site"[^>]*data-panel="site"\s*>/', $html) === 1);
    $test->same(
        'chaque lien externe porte noopener',
        substr_count($html, 'target="_blank"'),
        substr_count($html, 'rel="noopener noreferrer"'),
    );
};
