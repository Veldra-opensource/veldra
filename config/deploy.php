<?php

declare(strict_types=1);

use AtlasTorrent\Core\Env;

return [
    // Jeton qui autorise le vidage des caches (route /deploy-clear), appelé
    // par le workflow GitHub Actions après le dépôt FTP. Secret de .env,
    // jamais du code.
    'token' => Env::get('DEPLOY_TOKEN', ''),
];
