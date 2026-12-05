<?php

declare(strict_types=1);

/**
 * Variables lues dans une méthode de contrôleur sans y être jamais affectées.
 *
 * Une variable inconnue vaut null en PHP, avec un simple avertissement : un
 * copier-coller d'une méthode à l'autre (« $input » de submit() repris dans
 * update()) a ainsi vidé en silence les attributs de chaque modification de
 * torrent. Ce garde-fou lit les sources sans base ni serveur.
 */
return static function (TestRunner $test): void {
    $test->suite('Contrôleurs : variables non définies');

    $racine = dirname(__DIR__, 2) . '/app/Controllers';
    $fichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($racine, FilesystemIterator::SKIP_DOTS));
    $problemes = [];

    foreach ($fichiers as $fichier) {
        if ($fichier->getExtension() !== 'php') {
            continue;
        }

        $jetons = token_get_all((string) file_get_contents($fichier->getPathname()));

        foreach (undefinedVariables($jetons) as [$methode, $variable, $ligne]) {
            $problemes[] = substr($fichier->getPathname(), strlen($racine) + 1)
                . ':' . $ligne . ' ' . $methode . '() lit ' . $variable;
        }
    }

    $test->same('aucune variable lue sans être définie', [], $problemes);
};

/**
 * Parcourt chaque fonction (méthodes, closures, fonctions fléchées) et relève
 * les variables qui n'y sont ni paramètre, ni importée (use), ni affectée.
 * Volontairement simple : l'affectation est reconnue où qu'elle soit dans la
 * fonction, l'ordre n'est pas vérifié — seuls les oublis francs sont visés.
 *
 * @param array<int, mixed> $jetons
 * @return array<int, array{0: string, 1: string, 2: int}>
 */
function undefinedVariables(array $jetons): array
{
    $resultat = [];
    $n = count($jetons);

    for ($i = 0; $i < $n; $i++) {
        if (!is_array($jetons[$i]) || !in_array($jetons[$i][0], [T_FUNCTION, T_FN], true)) {
            continue;
        }

        // Nom (pour le message) et parenthèse des paramètres.
        $nom = '{closure}';
        $j = $i + 1;

        while ($j < $n && $jetons[$j] !== '(') {
            if (is_array($jetons[$j]) && $jetons[$j][0] === T_STRING) {
                $nom = $jetons[$j][1];
            }
            $j++;
        }

        $definies = ['$this' => true, '$GLOBALS' => true, '$_GET' => true, '$_POST' => true,
            '$_SERVER' => true, '$_COOKIE' => true, '$_FILES' => true, '$_SESSION' => true,
            '$_ENV' => true, '$_REQUEST' => true];

        // Paramètres et « use (...) » : tout ce qui précède le corps.
        $profondeur = 0;
        $fleche = $jetons[$i][0] === T_FN;

        for (; $j < $n; $j++) {
            $t = $jetons[$j];

            if ($t === '{' && !$fleche) {
                break;
            }
            if ($fleche && is_array($t) && $t[0] === T_DOUBLE_ARROW) {
                break;
            }
            if ($t === ';' && $profondeur === 0) {
                // Méthode abstraite ou d'interface : pas de corps.
                continue 2;
            }
            if ($t === '(') {
                $profondeur++;
            } elseif ($t === ')') {
                $profondeur--;
            } elseif (is_array($t) && $t[0] === T_VARIABLE) {
                $definies[$t[1]] = true;
            }
        }

        if ($fleche) {
            // Une fonction fléchée voit la portée parente : rien à vérifier.
            continue;
        }

        // Corps : jusqu'à l'accolade fermante correspondante, en sautant les
        // fonctions imbriquées (elles sont vérifiées pour leur propre compte).
        $profondeur = 0;
        $lus = [];

        for (; $j < $n; $j++) {
            $t = $jetons[$j];

            if ($t === '{' || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $profondeur++;
            } elseif ($t === '}') {
                $profondeur--;
                if ($profondeur === 0) {
                    break;
                }
            }

            if (is_array($t) && $t[0] === T_FUNCTION) {
                // Closure imbriquée : ses « use » lisent la portée courante,
                // son corps est ignoré ici.
                $k = $j + 1;
                $p = 0;
                $dansUse = false;
                for (; $k < $n; $k++) {
                    $u = $jetons[$k];
                    if ($u === '{') {
                        break;
                    }
                    if (is_array($u) && $u[0] === T_USE) {
                        $dansUse = true;
                    } elseif ($dansUse && is_array($u) && $u[0] === T_VARIABLE) {
                        $lus[] = [$u[1], $u[2], $k];
                    }
                }
                $p = 0;
                for (; $k < $n; $k++) {
                    if ($jetons[$k] === '{') {
                        $p++;
                    } elseif ($jetons[$k] === '}') {
                        $p--;
                        if ($p === 0) {
                            break;
                        }
                    }
                }
                $j = $k;
                continue;
            }

            if (is_array($t) && $t[0] === T_FN) {
                // Fonction fléchée imbriquée : ses paramètres valent pour
                // son expression, lue avec la portée courante.
                for ($k = $j + 1; $k < $n; $k++) {
                    $u = $jetons[$k];
                    if (is_array($u) && $u[0] === T_DOUBLE_ARROW) {
                        break;
                    }
                    if (is_array($u) && $u[0] === T_VARIABLE) {
                        $definies[$u[1]] = true;
                    }
                }
                $j = $k;
                continue;
            }

            if (!is_array($t) || $t[0] !== T_VARIABLE) {
                continue;
            }

            if (estAffectee($jetons, $j)) {
                $definies[$t[1]] = true;
            } else {
                $lus[] = [$t[1], $t[2], $j];
            }
        }

        foreach ($lus as [$variable, $ligne]) {
            if (!isset($definies[$variable])) {
                $resultat[] = [$nom, $variable, $ligne];
                $definies[$variable] = true; // une fois par variable suffit
            }
        }
    }

    return $resultat;
}

/**
 * La variable en position $j est-elle affectée (ou déclarée) à cet endroit ?
 *
 * @param array<int, mixed> $jetons
 */
function estAffectee(array $jetons, int $j): bool
{
    $suivant = prochainSignificatif($jetons, $j, 1);
    $precedent = prochainSignificatif($jetons, $j, -1);
    $affectations = [T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_CONCAT_EQUAL,
        T_MOD_EQUAL, T_AND_EQUAL, T_OR_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL,
        T_COALESCE_EQUAL, T_POW_EQUAL];

    // $x = …, $x[] = …, $x['a'] = … (un tableau créé par écriture).
    $k = $suivant;
    while ($k !== null && $jetons[$k] === '[') {
        $p = 0;
        for (; $k < count($jetons); $k++) {
            if ($jetons[$k] === '[') {
                $p++;
            } elseif ($jetons[$k] === ']') {
                $p--;
                if ($p === 0) {
                    break;
                }
            }
        }
        $k = prochainSignificatif($jetons, $k, 1);
    }
    if ($k !== null && ($jetons[$k] === '=' || (is_array($jetons[$k]) && in_array($jetons[$k][0], $affectations, true)))) {
        return true;
    }

    if ($precedent !== null && is_array($jetons[$precedent])) {
        // static $x, global $x, catch (E $x), foreach (… as $x / as $k => $x), &$x en référence.
        if (in_array($jetons[$precedent][0], [T_STATIC, T_GLOBAL, T_AS, T_DOUBLE_ARROW, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            return true;
        }
    }

    // Destructuration : [$a, $b] = … ou list($a, $b) = …
    $p = 0;
    for ($k = $j - 1; $k >= 0; $k--) {
        $t = $jetons[$k];
        if ($t === ']' || $t === ')') {
            $p++;
        } elseif ($t === '[' || $t === '(') {
            if ($p === 0) {
                $avant = prochainSignificatif($jetons, $k, -1);
                $fermante = fermante($jetons, $k);
                $apres = $fermante === null ? null : prochainSignificatif($jetons, $fermante, 1);
                if ($apres !== null && $jetons[$apres] === '=' && ($t === '[' || ($avant !== null && is_array($jetons[$avant]) && $jetons[$avant][0] === T_LIST))) {
                    return true;
                }
                if ($t === '(' && $avant !== null && is_array($jetons[$avant]) && $jetons[$avant][0] === T_FOREACH) {
                    // foreach ($x as …) lit $x ; seules les variables après « as » sont écrites.
                    return false;
                }
                return false;
            }
            $p--;
        } elseif ($t === ';' || $t === '{' || $t === '}') {
            return false;
        }
    }

    return false;
}

/**
 * @param array<int, mixed> $jetons
 */
function prochainSignificatif(array $jetons, int $j, int $pas): ?int
{
    for ($k = $j + $pas; $k >= 0 && $k < count($jetons); $k += $pas) {
        if (is_array($jetons[$k]) && in_array($jetons[$k][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        if ($jetons[$k] === '&') {
            continue;
        }
        return $k;
    }

    return null;
}

/**
 * @param array<int, mixed> $jetons
 */
function fermante(array $jetons, int $ouvrante): ?int
{
    $ouvre = $jetons[$ouvrante];
    $ferme = $ouvre === '[' ? ']' : ')';
    $p = 0;
    for ($k = $ouvrante; $k < count($jetons); $k++) {
        if ($jetons[$k] === $ouvre) {
            $p++;
        } elseif ($jetons[$k] === $ferme) {
            $p--;
            if ($p === 0) {
                return $k;
            }
        }
    }

    return null;
}
