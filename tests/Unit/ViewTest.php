<?php

declare(strict_types=1);

use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\View\View;

return static function (TestRunner $test): void {
    $test->suite('View');

    $view = new View(dirname(__DIR__, 2) . '/views');
    $view->share('csrfToken', '');

    $test->assert('vue existante détectée', $view->exists('errors.generic'));
    $test->assert('vue absente non détectée', !$view->exists('errors.inexistante'));

    // La page d'erreur sert de témoin : elle traverse le layout complet sans
    // dépendre d'un utilisateur connecté ni d'un service.
    $html = $view->render('errors.generic', [
        'title' => 'Accueil',
        'status' => 404,
        'message' => 'Page introuvable.',
        'trace' => null,
        'displayPreferences' => ['chatSize' => 'max'],
    ]);

    $test->assert('layout appliqué', str_contains($html, '<!DOCTYPE html>'));

    // Vérifie un élément propre au corps de la vue, absent du layout : chercher
    // « Veldra » passerait à cause du titre, même avec un corps vide.
    $test->assert('corps de la vue injecté', str_contains($html, 'class="error__title"'));
    $test->assert('titre transmis au layout', str_contains($html, '<title>Accueil'));
    $test->assert('le thème sombre est le défaut du site', str_contains($html, 'data-theme="dark"'));
    $test->assert('le suivi du système n’est pas activé par défaut', !str_contains($html, 'data-theme-auto'));
    $test->assert('le défaut de taille du chat est maximisé', str_contains($html, 'data-chat-default-size="max"'));

    // Deux rendus successifs sur la même instance ne doivent pas se contaminer.
    $second = $view->render('errors.generic', [
        'title' => 'Accueil',
        'status' => 404,
        'message' => 'Page introuvable.',
        'trace' => null,
        'displayPreferences' => ['chatSize' => 'max'],
    ]);
    $test->same('rendu reproductible', $html, $second);
    $test->assert('aucune balise style', !str_contains($html, '<style'));
    $test->assert('aucun script inline', preg_match('/<script(?![^>]*\ssrc=)/', $html) !== 1);
    $test->assert('l’invitation à l’application Android est rendue', str_contains($html, 'data-app-invite'));
    $test->assert('l’invitation reste fermée tant que le script n’a pas décidé', preg_match('/<dialog[^>]*data-app-invite[^>]*\sopen/', $html) !== 1);
    $test->assert('l’invitation mène à la dernière version publiée', str_contains($html, 'https://github.com/Veldra-opensource/veldra-mobile/releases/latest'));

    $sidebarView = new View(dirname(__DIR__, 2) . '/views');
    $sidebar = $sidebarView->include('partials.sidebar', [
        'currentUser' => new stdClass(),
        'siteName' => 'Veldra',
        'can' => static fn (string $permission): bool => true,
        'active' => 'forum',
        'messagesUnread' => 0,
        'gamesLink' => false,
    ]);
    $forumPosition = strpos($sidebar, '<span class="sidebar__link-text">Forum</span>');
    $chatPosition = strpos($sidebar, 'data-chat-toggle');
    $messagesPosition = strpos($sidebar, '<span class="sidebar__link-text">Messages</span>');

    $test->assert(
        'le bouton Chat est placé entre Forum et Messages',
        $forumPosition !== false && $chatPosition !== false && $messagesPosition !== false
            && $forumPosition < $chatPosition && $chatPosition < $messagesPosition,
    );
    $test->assert('les menus staff ne figurent plus dans la barre latérale', !str_contains($sidebar, 'href="/moderation"') && !str_contains($sidebar, 'href="/administration"'));
    $test->assert('le raccourci Chat reste accessible au clavier', str_contains($sidebar, 'aria-label="Ouvrir le chat de la communauté"'));
    $test->assert('Chat possède une icône distincte du Forum', str_contains($sidebar, '<circle cx="8.5" cy="11.5" r=".75"/>'));

    $user = new \AtlasTorrent\Models\User(
        id: 1,
        username: 'Test',
        primaryRoleId: 1,
        uploaded: 0,
        creditedUpload: 0,
        downloaded: 0,
        seedtimeSeconds: 0,
        bonusPoints: 0.0,
        invites: 0,
        experience: 0,
        level: 1,
        reputation: 0,
        restrictionLevel: 0,
        isPreview: false,
        avatarPath: null,
        bannerPath: null,
        signature: null,
        theme: 'dark',
        createdAt: '2025-01-01 00:00:00',
    );
    $permissions = ['moderation.view_reports', 'admin.settings'];
    $menu = $sidebarView->include('partials.account-menu', [
        'user' => $user,
        'csrfToken' => 'test-token',
        'active' => 'moderation',
        'can' => static fn (string $permission): bool => in_array($permission, $permissions, true),
    ]);
    $positionModeration = strpos($menu, 'href="/moderation"');
    $positionAdministration = strpos($menu, 'href="/administration"');
    $positionLogout = strpos($menu, 'action="/connexion/deconnexion"');
    $test->assert(
        'Modération et Administration précèdent Déconnexion dans le menu du compte',
        $positionModeration !== false && $positionAdministration !== false && $positionLogout !== false
            && $positionModeration < $positionAdministration && $positionAdministration < $positionLogout,
    );

    $menuSansDroit = $sidebarView->include('partials.account-menu', [
        'user' => $user,
        'csrfToken' => 'test-token',
        'active' => '',
        'can' => static fn (string $permission): bool => false,
    ]);
    $test->assert(
        'les liens staff restent masqués sans permission',
        !str_contains($menuSansDroit, 'href="/moderation"') && !str_contains($menuSansDroit, 'href="/administration"'),
    );

    $chatPanel = $sidebarView->include('partials.global-chat', ['displayPreferences' => ['chatSize' => 'max']]);
    $test->assert('le bouton flottant en bas à droite a été retiré', !str_contains($chatPanel, 'data-chat-toggle'));
    $resizePosition = strpos($chatPanel, 'data-chat-resize');
    $closePosition = strpos($chatPanel, 'data-chat-close');
    $test->assert(
        'le contrôle de taille est à côté de Fermer',
        $resizePosition !== false && $closePosition !== false && $resizePosition < $closePosition,
    );
    $test->assert('la fenêtre du chat démarre maximisée', str_contains($chatPanel, 'data-chat-maximized'));

    $chatNormal = $sidebarView->include('partials.global-chat', ['displayPreferences' => ['chatSize' => 'normal']]);
    $test->assert('le choix Fenêtre retire la taille maximisée par défaut', !str_contains($chatNormal, 'data-chat-maximized'));

    $test->throws(
        'traversée de répertoire impossible',
        NotFoundException::class,
        static fn () => $view->render('../../.env'),
    );

    $test->suite('Échappement');

    $test->same('balises neutralisées', '&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
    $test->same('guillemets neutralisés', '&quot; onload=&quot;x', e('" onload="x'));
    $test->same('valeur nulle rendue vide', '', e(null));
};
