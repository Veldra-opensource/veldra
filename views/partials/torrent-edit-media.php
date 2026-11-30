<?php

declare(strict_types=1);

/**
 * Correction d'une publication : tout ce que le .torrent et ses pièces jointes
 * contiennent, pas seulement ce qui se modifie.
 *
 * Un refus pour « manque d'information » se répare en voyant l'ensemble : la
 * liste des fichiers aide à retrouver l'œuvre, les captures et la fiche
 * technique se remplacent ici.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $torrent
 * @var array<int, array<string, mixed>> $files
 * @var array<int, array<string, mixed>> $screenshots
 * @var int $maxScreenshots
 */

$fichiers = array_values(array_filter($files, static fn (array $f): bool => (int) ($f['is_padding'] ?? 0) === 0));
?>
<section class="upload__section">
    <h2 class="upload__section-title">Le contenu du torrent</h2>

    <p class="field__hint">
        <?= e(format_bytes((int) $torrent['size_bytes'])) ?> ·
        <?= e(count($fichiers)) ?> fichier<?= count($fichiers) > 1 ? 's' : '' ?>.
        Le fichier .torrent ne se remplace pas : son contenu est celui que les clients partagent.
    </p>

    <?php if ($fichiers !== []) : ?>
        <ul class="torrent-files">
            <?php foreach ($fichiers as $fichier) : ?>
                <li class="torrent-files__item">
                    <span class="torrent-files__name"><?= e($fichier['path']) ?></span>
                    <span class="torrent-files__size"><?= e(format_bytes((int) $fichier['size_bytes'])) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="upload__section">
    <h2 class="upload__section-title">Les captures d’écran</h2>

    <?php if ($screenshots !== []) : ?>
        <div class="shots">
            <?php foreach ($screenshots as $rang => $capture) : ?>
                <figure class="shots__item">
                    <img class="shots__image" src="/captures/<?= e($capture['filename']) ?>" alt="" loading="lazy">
                    <?php if ($rang === 0) : ?>
                        <figcaption class="shots__badge">Miniature</figcaption>
                    <?php endif; ?>
                    <label class="shots__delete">
                        <input type="checkbox" name="remove_screenshots[]" value="<?= e($capture['filename']) ?>">
                        Supprimer
                    </label>
                </figure>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?= $view->include('components.file-field', [
        'name' => 'screenshots[]',
        'label' => 'Ajouter des images',
        'accept' => 'image/jpeg,image/png,image/gif,image/webp',
        'icon' => 'image',
        'multiple' => true,
        'attributes' => 'data-screenshots',
        'hint' => e($maxScreenshots) . ' images au maximum en tout. Les images ajoutées se placent
            après celles déjà présentes ; la première de la liste sert de miniature.',
    ]) ?>

    <div class="shots" data-screenshot-previews hidden></div>
</section>

<section class="upload__section">
    <h2 class="upload__section-title">La fiche technique</h2>

    <?php if (trim((string) ($torrent['nfo'] ?? '')) !== '') : ?>
        <p class="field__hint">
            <?= ($torrent['nfo_source'] ?? '') === 'generated'
                ? 'Fiche reconstituée automatiquement à partir du .torrent.'
                : 'Fiche jointe à la publication.' ?>
        </p>
        <pre class="nfo nfo--edit"><?= e($torrent['nfo']) ?></pre>
    <?php endif; ?>

    <?= $view->include('components.file-field', [
        'name' => 'nfo',
        'label' => 'Remplacer par un fichier .nfo',
        'accept' => '.nfo,.txt',
        'icon' => 'file-text',
        'hint' => 'Facultatif. Sans nouveau fichier, la fiche actuelle est conservée.',
    ]) ?>
</section>
