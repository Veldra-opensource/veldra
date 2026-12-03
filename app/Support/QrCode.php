<?php

declare(strict_types=1);

namespace AtlasTorrent\Support;

use InvalidArgumentException;

/**
 * Générateur de QR codes (ISO/IEC 18004), sans dépendance.
 *
 * Volontairement réduit à ce dont le site a besoin : mode octet, correction
 * d'erreur M, versions 1 à 6 (jusqu'à 106 octets). Le rendu est un SVG
 * intégrable directement dans une page, sans image ni script tiers.
 */
final class QrCode
{
    /**
     * Blocs de correction pour le niveau M : [codewords de correction par
     * bloc, [données par bloc…]].
     *
     * @var array<int, array{0: int, 1: array<int, int>}>
     */
    private const BLOCKS_M = [
        1 => [10, [16]],
        2 => [16, [28]],
        3 => [26, [44]],
        4 => [18, [32, 32]],
        5 => [24, [43, 43]],
        6 => [16, [27, 27, 27, 27]],
    ];

    /** Centres des motifs d'alignement. */
    private const ALIGNMENT = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34]];

    /** Bits de reste après les données. */
    private const REMAINDER = [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7];

    /** @var array<int, array<int, bool>> */
    private array $modules = [];

    /** @var array<int, array<int, bool>> */
    private array $reserved = [];

    private int $size = 0;

    /**
     * Matrice du QR code : true = module sombre.
     *
     * @return array<int, array<int, bool>>
     */
    public static function matrix(string $data, ?int $forcedMask = null): array
    {
        return (new self())->build($data, $forcedMask);
    }

    /**
     * SVG carré, marge (zone calme) de 4 modules comprise.
     */
    public static function svg(string $data, int $pixels = 240): string
    {
        $matrix = self::matrix($data);
        $n = count($matrix);
        $total = $n + 8;
        $path = '';

        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= sprintf('M%d %dh1v1h-1z', $x + 4, $y + 4);
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%2$d" height="%2$d" shape-rendering="crispEdges" role="img" aria-label="QR code">'
            . '<rect width="%1$d" height="%1$d" fill="#fff"/><path d="%3$s" fill="#000"/></svg>',
            $total,
            $pixels,
            $path,
        );
    }

    /**
     * @return array<int, array<int, bool>>
     */
    private function build(string $data, ?int $forcedMask): array
    {
        $version = $this->versionFor(strlen($data));
        $this->size = 17 + 4 * $version;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->reserved = $this->modules;

        $this->placeFunctionPatterns($version);
        $codewords = $this->codewords($data, $version);
        $this->placeData($codewords, self::REMAINDER[$version]);

        $base = $this->modules;
        $meilleur = null;
        $meilleurScore = PHP_INT_MAX;

        foreach ($forcedMask !== null ? [$forcedMask] : range(0, 7) as $mask) {
            $this->modules = $base;
            $this->applyMask($mask);
            $this->placeFormat($mask);
            $score = $forcedMask !== null ? 0 : $this->penalty();

            if ($score < $meilleurScore) {
                $meilleurScore = $score;
                $meilleur = $this->modules;
            }
        }

        return $meilleur ?? $base;
    }

    private function versionFor(int $length): int
    {
        foreach (self::BLOCKS_M as $version => [, $blocks]) {
            // 4 bits de mode + 8 bits de longueur (versions 1 à 9).
            if ($length + 2 <= array_sum($blocks)) {
                return $version;
            }
        }

        throw new InvalidArgumentException('Données trop longues pour ce QR code.');
    }

    private function placeFunctionPatterns(int $version): void
    {
        foreach ([[0, 0], [$this->size - 7, 0], [0, $this->size - 7]] as [$x, $y]) {
            $this->finder($x, $y);
        }

        // Motifs de synchronisation.
        for ($i = 8; $i < $this->size - 8; $i++) {
            $this->set($i, 6, $i % 2 === 0);
            $this->set(6, $i, $i % 2 === 0);
        }

        $centres = self::ALIGNMENT[$version];
        foreach ($centres as $cy) {
            foreach ($centres as $cx) {
                $coin = ($cx === 6 && $cy === 6)
                    || ($cx === 6 && $cy === end($centres))
                    || ($cx === end($centres) && $cy === 6);

                if (!$coin) {
                    $this->alignment($cx, $cy);
                }
            }
        }

        // Emplacements des informations de format, et module sombre fixe.
        for ($i = 0; $i < 9; $i++) {
            $this->reserved[8][$i] = true;
            $this->reserved[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $this->reserved[8][$this->size - 1 - $i] = true;
            $this->reserved[$this->size - 1 - $i][8] = true;
        }
        $this->set(8, $this->size - 8, true);
    }

    private function finder(int $x0, int $y0): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $x0 + $dx;
                $y = $y0 + $dy;

                if ($x < 0 || $y < 0 || $x >= $this->size || $y >= $this->size) {
                    continue;
                }

                $anneau = max(abs($dx - 3), abs($dy - 3));
                $this->set($x, $y, $anneau !== 2 && $anneau !== 4);
            }
        }
    }

    private function alignment(int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->reserved[$y][$x] = true;
    }

    /**
     * @return array<int, int>
     */
    private function codewords(string $data, int $version): array
    {
        [$ecLength, $blocks] = self::BLOCKS_M[$version];
        $capacite = array_sum($blocks);

        $bits = '0100' . str_pad(decbin(strlen($data)), 8, '0', STR_PAD_LEFT);
        foreach (str_split($data) as $octet) {
            $bits .= str_pad(decbin(ord($octet)), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacite * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);

        $octets = array_map('bindec', str_split($bits, 8));
        for ($pad = 0; count($octets) < $capacite; $pad++) {
            $octets[] = $pad % 2 === 0 ? 0xEC : 0x11;
        }

        $donnees = [];
        $corrections = [];
        $offset = 0;
        foreach ($blocks as $taille) {
            $bloc = array_slice($octets, $offset, $taille);
            $offset += $taille;
            $donnees[] = $bloc;
            $corrections[] = self::reedSolomon($bloc, $ecLength);
        }

        $resultat = [];
        for ($i = 0; $i < max($blocks); $i++) {
            foreach ($donnees as $bloc) {
                if (isset($bloc[$i])) {
                    $resultat[] = $bloc[$i];
                }
            }
        }
        for ($i = 0; $i < $ecLength; $i++) {
            foreach ($corrections as $bloc) {
                $resultat[] = $bloc[$i];
            }
        }

        return $resultat;
    }

    /**
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private static function reedSolomon(array $data, int $degree): array
    {
        [$exp, $log] = self::galois();

        // Polynôme générateur : produit des (x - α^i).
        $gen = [1];
        for ($i = 0; $i < $degree; $i++) {
            $suivant = array_fill(0, count($gen) + 1, 0);
            foreach ($gen as $j => $coef) {
                $suivant[$j] ^= $coef;
                $suivant[$j + 1] ^= $coef === 0 ? 0 : $exp[($log[$coef] + $i) % 255];
            }
            $gen = $suivant;
        }

        $reste = array_merge($data, array_fill(0, $degree, 0));
        for ($i = 0; $i < count($data); $i++) {
            $facteur = $reste[$i];
            if ($facteur === 0) {
                continue;
            }
            foreach ($gen as $j => $coef) {
                if ($coef !== 0) {
                    $reste[$i + $j] ^= $exp[($log[$coef] + $log[$facteur]) % 255];
                }
            }
        }

        return array_slice($reste, count($data));
    }

    /**
     * Tables du corps de Galois GF(256), polynôme 0x11D.
     *
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private static function galois(): array
    {
        static $tables = null;

        if ($tables === null) {
            $exp = [];
            $log = array_fill(0, 256, 0);
            $x = 1;
            for ($i = 0; $i < 255; $i++) {
                $exp[$i] = $x;
                $log[$x] = $i;
                $x <<= 1;
                if ($x & 0x100) {
                    $x ^= 0x11D;
                }
            }
            $tables = [$exp, $log];
        }

        return $tables;
    }

    /**
     * @param array<int, int> $codewords
     */
    private function placeData(array $codewords, int $remainder): void
    {
        $bits = '';
        foreach ($codewords as $c) {
            $bits .= str_pad(decbin($c), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', $remainder);

        $i = 0;
        $haut = true;
        for ($x = $this->size - 1; $x > 0; $x -= 2) {
            if ($x === 6) {
                $x--;
            }
            for ($n = 0; $n < $this->size; $n++) {
                $y = $haut ? $this->size - 1 - $n : $n;
                foreach ([$x, $x - 1] as $cx) {
                    if (!$this->reserved[$y][$cx]) {
                        $this->modules[$y][$cx] = ($bits[$i] ?? '0') === '1';
                        $i++;
                    }
                }
            }
            $haut = !$haut;
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->reserved[$y][$x]) {
                    continue;
                }

                $inverser = match ($mask) {
                    0 => ($y + $x) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($y + $x) % 3 === 0,
                    4 => (intdiv($y, 2) + intdiv($x, 3)) % 2 === 0,
                    5 => ($y * $x) % 2 + ($y * $x) % 3 === 0,
                    6 => (($y * $x) % 2 + ($y * $x) % 3) % 2 === 0,
                    default => (($y + $x) % 2 + ($y * $x) % 3) % 2 === 0,
                };

                if ($inverser) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    private function placeFormat(int $mask): void
    {
        // Niveau M = 00, suivi du masque, puis BCH(15,5) et masque fixe.
        $donnees = $mask;
        $reste = $donnees << 10;
        for ($i = 14; $i >= 10; $i--) {
            if ($reste & (1 << $i)) {
                $reste ^= 0x537 << ($i - 10);
            }
        }
        $format = (($donnees << 10) | $reste) ^ 0x5412;

        for ($i = 0; $i < 15; $i++) {
            $bit = (($format >> $i) & 1) === 1;

            // Autour du motif de position en haut à gauche.
            if ($i < 6) {
                $this->modules[$i][8] = $bit;
            } elseif ($i < 8) {
                $this->modules[$i + 1][8] = $bit;
            } elseif ($i === 8) {
                $this->modules[8][7] = $bit;
            } else {
                $this->modules[8][14 - $i] = $bit;
            }

            // Copie : en bas à gauche, puis en haut à droite.
            if ($i < 8) {
                $this->modules[8][$this->size - 1 - $i] = $bit;
            } else {
                $this->modules[$this->size - 15 + $i][8] = $bit;
            }
        }

        $this->modules[$this->size - 8][8] = true;
    }

    /**
     * Pénalité du masque (règles N1 à N4 de la norme).
     */
    private function penalty(): int
    {
        $n = $this->size;
        $score = 0;
        $sombres = 0;

        for ($y = 0; $y < $n; $y++) {
            foreach ([true, false] as $ligne) {
                $suite = 1;
                for ($x = 1; $x < $n; $x++) {
                    $a = $ligne ? $this->modules[$y][$x] : $this->modules[$x][$y];
                    $b = $ligne ? $this->modules[$y][$x - 1] : $this->modules[$x - 1][$y];
                    if ($a === $b) {
                        $suite++;
                        if ($suite === 5) {
                            $score += 3;
                        } elseif ($suite > 5) {
                            $score++;
                        }
                    } else {
                        $suite = 1;
                    }
                }
            }
        }

        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $this->modules[$y][$x];
                if ($c === $this->modules[$y][$x + 1] && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        $motifs = ['10111010000', '00001011101'];
        for ($y = 0; $y < $n; $y++) {
            $ligne = '';
            $colonne = '';
            for ($x = 0; $x < $n; $x++) {
                $ligne .= $this->modules[$y][$x] ? '1' : '0';
                $colonne .= $this->modules[$x][$y] ? '1' : '0';
                $sombres += $this->modules[$y][$x] ? 1 : 0;
            }
            foreach ($motifs as $motif) {
                $score += 40 * (substr_count($ligne, $motif) + substr_count($colonne, $motif));
            }
        }

        $score += intdiv(abs(intdiv($sombres * 100, $n * $n) - 50), 5) * 10;

        return $score;
    }
}
