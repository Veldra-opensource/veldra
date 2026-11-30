<?php

declare(strict_types=1);

/**
 * Console du propriétaire : terminal et MySQL.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var string $csrfToken
 * @var bool $unlocked
 * @var int $remaining
 * @var array<string, string> $targets
 * @var string $target
 * @var string $command
 * @var string $query
 * @var array{exit: int|null, output: string, timed_out: bool, truncated: bool, duration_ms: int}|null $terminalResult
 * @var string|null $terminalError
 * @var array{columns: list<string>, rows: list<list<string|null>>, affected: int|null, truncated: bool, error: string|null, duration_ms: int}|null $sqlResult
 * @var string|null $sqlError
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Console</h1>
        <p class="page__subtitle">
            Terminal et MySQL, réservés au propriétaire. Rien de ce qui est tapé
            ici n'est enregistré.
        </p>
    </div>
</header>

<div class="alert alert--warning" role="alert">
    Chaque commande et chaque requête s'exécutent pour de vrai, sans
    annulation possible. Vérifiez la cible avant de valider.
</div>

<?php if (!$unlocked) : ?>
    <section class="card">
        <h2 class="settings__section">Déverrouiller la console</h2>
        <p class="muted">Ressaisissez votre mot de passe. La console se reverrouille au bout de 15 minutes.</p>

        <form class="form" method="post" action="/administration/console/deverrouiller" autocomplete="off">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <?= $view->include('components.field', [
                'name' => 'password',
                'label' => 'Mot de passe',
                'type' => 'password',
                'required' => true,
                'autofocus' => true,
                'value' => '',
                'attributes' => ['autocomplete' => 'current-password'],
            ]) ?>
            <button class="button button--primary" type="submit">Déverrouiller</button>
        </form>
    </section>
<?php else : ?>
    <section class="card">
        <div class="console__bar">
            <p class="muted">Console ouverte encore <?= e((string) intdiv($remaining, 60)) ?> min.</p>
            <form method="post" action="/administration/console/verrouiller">
                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                <button class="button button--ghost" type="submit">Verrouiller</button>
            </form>
        </div>
    </section>

    <section class="card">
        <h2 class="settings__section">Terminal</h2>

        <form class="form" method="post" action="/administration/console/terminal" autocomplete="off">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

            <div class="field">
                <label class="field__label" for="champ-target">Cible</label>
                <select class="field__input" id="champ-target" name="target">
                    <?php foreach ($targets as $name => $label) : ?>
                        <option value="<?= e($name) ?>" <?= $name === $target ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?= $view->include('components.field', [
                'name' => 'command',
                'label' => 'Commande',
                'type' => 'textarea',
                'rows' => 3,
                'required' => true,
                'value' => $command,
                'hint' => 'Exécutée par /bin/sh, sans interaction (pas de sudo ni de mot de passe). Durée et sortie limitées.',
                'attributes' => ['spellcheck' => 'false'],
            ]) ?>

            <button class="button button--primary" type="submit">Exécuter</button>
        </form>

        <?php if ($terminalError !== null) : ?>
            <div class="alert alert--danger" role="alert"><?= e($terminalError) ?></div>
        <?php endif; ?>

        <?php if ($terminalResult !== null) : ?>
            <p class="muted">
                <?php if ($terminalResult['timed_out']) : ?>
                    Interrompue : délai dépassé.
                <?php else : ?>
                    Code de sortie <?= e((string) $terminalResult['exit']) ?>
                <?php endif; ?>
                · <?= e((string) $terminalResult['duration_ms']) ?> ms
                <?php if ($terminalResult['truncated']) : ?>· sortie tronquée<?php endif; ?>
            </p>
            <pre class="console__output"><?= e($terminalResult['output'] === '' ? '(aucune sortie)' : $terminalResult['output']) ?></pre>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 class="settings__section">MySQL</h2>

        <form class="form" method="post" action="/administration/console/mysql" autocomplete="off">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">

            <?= $view->include('components.field', [
                'name' => 'query',
                'label' => 'Requête',
                'type' => 'textarea',
                'rows' => 5,
                'required' => true,
                'value' => $query,
                'hint' => 'Une seule requête à la fois. ' . AtlasTorrent\Services\Staff\Console\SqlConsole::MAX_ROWS . ' lignes affichées au plus.',
                'attributes' => ['spellcheck' => 'false'],
            ]) ?>

            <button class="button button--primary" type="submit">Exécuter</button>
        </form>

        <?php if ($sqlError !== null) : ?>
            <div class="alert alert--danger" role="alert"><?= e($sqlError) ?></div>
        <?php endif; ?>

        <?php if ($sqlResult !== null) : ?>
            <?php if ($sqlResult['error'] !== null) : ?>
                <pre class="console__output console__output--error"><?= e($sqlResult['error']) ?></pre>
            <?php elseif ($sqlResult['columns'] !== []) : ?>
                <p class="muted">
                    <?= e((string) count($sqlResult['rows'])) ?> ligne(s)
                    <?php if ($sqlResult['truncated']) : ?>(tronqué)<?php endif; ?>
                    · <?= e((string) $sqlResult['duration_ms']) ?> ms
                </p>
                <div class="table">
                    <table>
                        <thead>
                            <tr>
                                <?php foreach ($sqlResult['columns'] as $column) : ?>
                                    <th scope="col"><?= e($column) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sqlResult['rows'] as $row) : ?>
                                <tr>
                                    <?php foreach ($row as $value) : ?>
                                        <td class="console__cell"><?= $value === null ? '<span class="muted">NULL</span>' : e($value) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <p class="muted">
                    <?= e((string) $sqlResult['affected']) ?> ligne(s) affectée(s)
                    · <?= e((string) $sqlResult['duration_ms']) ?> ms
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
