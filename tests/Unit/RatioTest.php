<?php

declare(strict_types=1);

use AtlasTorrent\Models\User;

/**
 * Ratio en solde : +1 par tranche de 10 Gio envoyée, −1 par tranche reçue.
 */
return static function (TestRunner $test): void {
    $test->suite('Ratio');

    $go = 1_073_741_824;

    $membre = static fn (int $envoye, int $credite, int $recu): User => new User(
        1, 'membre', 3, $envoye, $credite, $recu, 0, 0.0, 0, 0, 1, 0, 0, false, null, null, null, 'dark', '2026-01-01 00:00:00',
    );

    $test->same('rien échangé : pas de ratio', null, $membre(0, 0, 0)->ratio());
    $test->same('10 Go envoyés : ratio 1', 1.0, $membre(10 * $go, 0, 0)->ratio());
    $test->same('10 Go envoyés puis 10 Go reçus : retour à 0', 0.0, $membre(10 * $go, 0, 10 * $go)->ratio());
    $test->same('l\'upload crédité compte', 1.0, $membre(5 * $go, 5 * $go, 0)->ratio());
    $test->same('reçu sans rien envoyer : négatif', -0.5, $membre(0, 0, 5 * $go)->ratio());
    $test->same('buffer de 50 Go : ratio 5', 5.0, $membre(0, 50 * $go, 0)->ratio());
    $test->same('500 Go nets pour atteindre 50', 50.0, $membre(500 * $go, 0, 0)->ratio());

    // Le cas qui a motivé le changement : 9,55 Go envoyés pour 270 Mo reçus
    // donnaient 36,31 en division, et donnent maintenant moins de 1.
    $test->same('cas du compte Test', 0.93, round($membre(8_108_900_352, 2_147_483_648, 282_483_296)->ratio(), 2));
    $test->same('format_ratio suit la même règle', '0,93', format_ratio(10_256_384_000, 282_483_296));
};
