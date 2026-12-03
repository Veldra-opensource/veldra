<?php

declare(strict_types=1);

use AtlasTorrent\Services\AppAuthorizationService;

/**
 * « Se connecter avec Veldra » : la part qui ne dépend pas de la base.
 *
 * L'empreinte PKCE doit être celle que calcule Veldra Upload (Python,
 * hashlib + base64url) : la valeur attendue a été calculée hors de PHP.
 */
return static function (TestRunner $test): void {
    $test->suite('Autorisation d’application (PKCE)');

    $verifier = 'veldra-upload-test-verifier-0123456789-abcdefghijklmnop';
    $test->same('empreinte S256 identique à celle de Python', '_ij6Y1a9i69xiCHUP2SgRB6qWO4q0qY8bTB0kGMh3zA', AppAuthorizationService::challengeFor($verifier));

    $test->assert('empreinte bien formée acceptée', AppAuthorizationService::validChallenge(AppAuthorizationService::challengeFor('x')));
    $test->assert('empreinte trop courte refusée', !AppAuthorizationService::validChallenge(str_repeat('a', 42)));
    $test->assert('empreinte trop longue refusée', !AppAuthorizationService::validChallenge(str_repeat('a', 44)));
    $test->assert('caractères étrangers refusés', !AppAuthorizationService::validChallenge(str_repeat('a', 42) . '/'));

    $test->assert('Veldra Upload est une application connue', AppAuthorizationService::client('veldra-upload') !== null);
    $test->assert('application inconnue refusée', AppAuthorizationService::client('autre-chose') === null);
    $test->same('Veldra Upload reçoit publication et ouverture du site', ['upload', 'site'], AppAuthorizationService::client('veldra-upload')['scopes'] ?? null);
};
