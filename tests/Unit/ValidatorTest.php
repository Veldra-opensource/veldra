<?php

declare(strict_types=1);

use AtlasTorrent\Core\Exceptions\ValidationException;
use AtlasTorrent\Core\Validation\Validator;

return static function (TestRunner $test): void {
    $test->suite('Validator');

    $nested = Validator::make(['keys' => ['p256dh' => 'public', 'auth' => 'secret', 'extra' => 'ignored']], [
        'keys.p256dh' => 'required|string', 'keys.auth' => 'required|string',
    ])->validate();
    $test->same('champs imbriqués validés sans données supplémentaires', ['keys' => ['p256dh' => 'public', 'auth' => 'secret']], $nested);
    $test->assert('parent scalaire rejeté', Validator::make(['keys' => 'invalid'], ['keys.auth' => 'required|string'])->fails());
    $test->assert('clé littérale avec point ne contourne pas la validation', Validator::make(['keys.auth' => 'secret'], ['keys.auth' => 'required|string'])->fails());

    // Jeu conforme aux règles d'inscription (FEATURES.md) : pseudo, mot de
    // passe et code secret numérique entre 0 et 100000000.
    $valid = Validator::make(
        [
            'username' => 'atlas_01',
            'password' => 'un-mot-de-passe-assez-long',
            'password_confirmation' => 'un-mot-de-passe-assez-long',
            'secret_code' => '42424242',
            'secret_code_confirmation' => '42424242',
        ],
        [
            'username' => 'required|alpha_dash|between:3,32',
            'password' => 'required|min:12|confirmed',
            'secret_code' => 'required|integer|between:0,100000000|confirmed',
        ],
    );

    $test->assert('jeu valide accepté', $valid->passes());
    $test->same('données validées retournées', 'atlas_01', $valid->validate()['username']);

    $invalid = Validator::make(
        ['username' => 'a!', 'secret_code' => '999999999'],
        ['username' => 'required|alpha_dash|min:3', 'secret_code' => 'integer|range:0,100000000'],
    );

    $test->assert('jeu invalide rejeté', $invalid->fails());
    $test->same('une erreur par champ fautif', ['username', 'secret_code'], array_keys($invalid->errors()));

    // min / max bornent la LONGUEUR d'une chaîne, même toute numérique : sinon
    // un mot de passe composé de chiffres serait rejeté par max:255, et une
    // limite de longueur deviendrait une limite de valeur.
    $test->assert(
        'max borne la longueur, pas la valeur',
        Validator::make(['password' => '918273645500192'], ['password' => 'string|max:255'])->passes(),
    );

    $test->assert(
        'chaîne trop longue rejetée',
        Validator::make(['pseudo' => str_repeat('a', 40)], ['pseudo' => 'max:32'])->fails(),
    );

    // range borne la valeur numérique, indépendamment de la longueur.
    $test->assert(
        'range accepte une valeur dans les bornes',
        Validator::make(['secret_code' => '42424242'], ['secret_code' => 'range:0,100000000'])->passes(),
    );

    $test->assert(
        'range rejette une valeur hors bornes',
        Validator::make(['secret_code' => '100000001'], ['secret_code' => 'range:0,100000000'])->fails(),
    );

    $test->assert(
        'range rejette une valeur non numérique',
        Validator::make(['secret_code' => 'abc'], ['secret_code' => 'range:0,100000000'])->fails(),
    );

    $test->assert(
        'confirmation divergente rejetée',
        Validator::make(
            ['secret_code' => '1', 'secret_code_confirmation' => '2'],
            ['secret_code' => 'required|confirmed'],
        )->fails(),
    );

    $test->assert(
        'champ optionnel absent ne bloque pas',
        Validator::make([], ['signature' => 'nullable|max:255'])->passes(),
    );

    $test->throws(
        'validate() lève une ValidationException',
        ValidationException::class,
        static fn () => Validator::make([], ['username' => 'required'])->validate(),
    );
};
