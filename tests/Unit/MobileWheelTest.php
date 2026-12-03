<?php

declare(strict_types=1);

use AtlasTorrent\Services\Mobile\MobileWheelService;

/**
 * Barème de la roue de la fortune mobile : poids cohérents et gain moyen
 * modéré (moins qu'une journée de seed d'un torrent, au tarif du site).
 */
return static function (TestRunner $test): void {
    $test->suite('Roue de la fortune mobile');

    $total = MobileWheelService::totalWeight();
    $test->same('poids : total de 1 000', 1000, $total);

    $ids = array_column(MobileWheelService::PRIZES, 'id');
    $test->same('cases : identifiants uniques', count($ids), count(array_unique($ids)));

    // Upload au tarif de la boutique (10 points le Go), freeleech au prix
    // d'une journée (250 points).
    $esperance = 0.0;

    foreach (MobileWheelService::PRIZES as $case) {
        $valeur = match ($case['kind']) {
            'points' => $case['amount'],
            'upload' => $case['amount'] * 10,
            default => 250,
        };
        $esperance += $valeur * $case['weight'] / $total;
    }

    $test->assert(sprintf('gain moyen d’un tour : %.1f points (≤ 24)', $esperance), $esperance <= 24.0);

    // Chaque tirage possible tombe sur une case, et chaque case a sa part.
    $comptes = array_fill(0, count(MobileWheelService::PRIZES), 0);

    for ($t = 1; $t <= $total; $t++) {
        $comptes[MobileWheelService::draw($t)]++;
    }

    $test->same('tirage : chaque case reçoit exactement son poids', array_column(MobileWheelService::PRIZES, 'weight'), $comptes);
};
