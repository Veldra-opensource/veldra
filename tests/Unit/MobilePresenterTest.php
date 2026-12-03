<?php

declare(strict_types=1);

use AtlasTorrent\Services\Mobile\MobileAdminPresenter;
use AtlasTorrent\Services\Mobile\MobilePresenter;

/**
 * Mise en forme pour l'application mobile.
 */
return static function (TestRunner $test): void {
    $test->suite('Présentation mobile');

    $p = new MobilePresenter();
    $ligne = ['id' => 1, 'title' => 'x', 'is_freeleech' => 1];

    $test->same('freeleech propre au torrent : badge', true, $p->torrent($ligne)['freeleech']);
    $test->same('pas de freeleech : pas de badge', false, $p->torrent(['is_freeleech' => 0] + $ligne)['freeleech']);
    // Pendant un freeleech global, le site marque toutes les lignes et
    // l'annonce par un bandeau : pas de badge par torrent.
    $test->same('freeleech global : pas de badge par torrent', false, $p->torrent(['freeleech_active' => true] + $ligne)['freeleech']);

    $propre = (new MobileAdminPresenter())->clean([
        'username' => 'a',
        'password_hash' => 'x',
        'passkey' => 'x',
        'nested' => ['secret_code_hash' => 'x', 'api_token' => 'x', 'ok' => 1],
        'objet' => (object) ['token_ciphertext' => 'x', 'level' => 2],
    ]);
    $test->same('secrets retirés à toute profondeur', ['username' => 'a', 'nested' => ['ok' => 1], 'objet' => ['level' => 2]], $propre);
};
