<?php

declare(strict_types=1);

/**
 * Codes de récupération, affichés une seule fois.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, string> $codes
 */

$view->extend('layouts.auth');
$view->start('content');
?>
<section class="auth-card auth-card--wide">
    <h1 class="auth-card__title">Conservez ces codes</h1>

    <div class="alert alert--warning" role="alert">
        Cette page ne sera plus jamais affichée. Sans adresse email, ces codes sont
        le seul moyen de récupérer votre compte si vous perdez votre mot de passe
        ou votre code secret.
    </div>

    <ul class="recovery-codes">
        <?php foreach ($codes as $code) : ?>
            <li class="recovery-codes__item"><?= e($code) ?></li>
        <?php endforeach; ?>
    </ul>

    <p class="auth-card__subtitle">
        Chaque code ne fonctionne qu'une fois. Notez-les sur papier ou rangez-les
        dans un gestionnaire de mots de passe.
    </p>

    <div class="credential-export" data-credential-export-confirmed="<?= e($credentialExportId ?? '') ?>">
        <p class="credential-export__note">Si le téléchargement des identifiants est indisponible, conservez le pseudo, le mot de passe et le code secret que vous avez saisis.</p>
    </div>

    <a class="button button--primary button--block" href="/connexion">
        J'ai conservé mes codes, aller à la connexion
    </a>
</section>
<?php $view->stop(); ?>
