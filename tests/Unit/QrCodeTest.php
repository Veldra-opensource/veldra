<?php

declare(strict_types=1);

use AtlasTorrent\Support\QrCode;

/**
 * Générateur de QR codes : structure de la matrice.
 *
 * Le contenu a été vérifié module par module contre une implémentation de
 * référence (python-qrcode) pour les huit masques et plusieurs longueurs ;
 * ces tests gardent les propriétés que tout lecteur exige.
 */
return static function (TestRunner $test): void {
    $test->suite('QR code');

    $code = 'veldra-qr:' . str_repeat('A', 43);
    $m = QrCode::matrix($code);
    $n = count($m);

    $test->same('version 4 pour un code de connexion (33 modules)', 33, $n);

    $finder = static function (array $m, int $x0, int $y0): bool {
        for ($y = 0; $y < 7; $y++) {
            for ($x = 0; $x < 7; $x++) {
                $anneau = max(abs($x - 3), abs($y - 3));
                if ($m[$y0 + $y][$x0 + $x] !== ($anneau !== 2)) {
                    return false;
                }
            }
        }

        return true;
    };

    $test->assert('motif de position en haut à gauche', $finder($m, 0, 0));
    $test->assert('motif de position en haut à droite', $finder($m, $n - 7, 0));
    $test->assert('motif de position en bas à gauche', $finder($m, 0, $n - 7));
    $test->assert('module sombre fixe', $m[$n - 8][8] === true);

    $synchro = true;
    for ($i = 8; $i < $n - 8; $i++) {
        $synchro = $synchro && $m[6][$i] === ($i % 2 === 0) && $m[$i][6] === ($i % 2 === 0);
    }
    $test->assert('motifs de synchronisation alternés', $synchro);

    $svg = QrCode::svg($code);
    $test->assert('SVG autonome', str_starts_with($svg, '<svg') && !str_contains($svg, '<script'));
    $test->throws('données trop longues refusées', InvalidArgumentException::class, static fn () => QrCode::matrix(str_repeat('x', 200)));
};
