<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

/**
 * Rapports de bug de l'application mobile, publiés en issues GitHub.
 *
 * Le jeton reste sur le serveur (SECURITY.md — aucun secret dans le code ni
 * dans l'application, dont le code est public). Il ne doit avoir que le droit
 * « Issues : écriture » sur le seul dépôt de l'application. Vide : la fonction
 * est désactivée et l'application le dit.
 */
return [
    'bug_reports' => [
        'token' => Env::get('GITHUB_BUG_REPORT_TOKEN', ''),
        'repository' => Env::get('GITHUB_BUG_REPORT_REPOSITORY', 'Veldra-opensource/veldra-mobile'),
        'api_base' => 'https://api.github.com',
    ],
];
