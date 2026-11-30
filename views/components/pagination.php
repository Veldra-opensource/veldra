<?php

declare(strict_types=1);

/**
 * Pagination.
 *
 * Affiche les contrôles seulement quand il y a plusieurs pages. La fenêtre
 * glissante garde la page courante visible avec deux voisins de chaque côté.
 *
 * @var int $page Page courante.
 * @var int $pages Nombre total de pages.
 * @var string $url Chemin de base, sans paramètre page.
 * @var array<string, string> $query Paramètres de requête à conserver (recherche…).
 * @var string $parameter Nom du paramètre de page. Deux listes affichées côte à
 *                        côte ont besoin de paramètres distincts pour ne pas
 *                        se déplacer l'une l'autre.
 */

$pages = max(1, $pages ?? 1);
$page = max(1, min($page ?? 1, $pages));
$query = $query ?? [];
$parameter = $parameter ?? 'page';

if ($pages <= 1) {
    return;
}

$href = static fn (int $target): string => $url . '?' . http_build_query($query + [$parameter => $target]);

$start = max(1, $page - 2);
$end = min($pages, $page + 2);
?>
<nav class="pagination" aria-label="Pagination">
    <?php if ($page > 1) : ?>
        <a class="pagination__link" href="<?= e($href($page - 1)) ?>" rel="prev">← Précédent</a>
    <?php endif; ?>

    <?php if ($start > 1) : ?>
        <a class="pagination__link" href="<?= e($href(1)) ?>">1</a>
        <?php if ($start > 2) : ?><span class="pagination__gap" aria-hidden="true">…</span><?php endif; ?>
    <?php endif; ?>

    <?php for ($i = $start; $i <= $end; ++$i) : ?>
        <?php if ($i === $page) : ?>
            <span class="pagination__link pagination__link--current" aria-current="page"><?= e($i) ?></span>
        <?php else : ?>
            <a class="pagination__link" href="<?= e($href($i)) ?>"><?= e($i) ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($end < $pages) : ?>
        <?php if ($end < $pages - 1) : ?><span class="pagination__gap" aria-hidden="true">…</span><?php endif; ?>
        <a class="pagination__link" href="<?= e($href($pages)) ?>"><?= e($pages) ?></a>
    <?php endif; ?>

    <?php if ($page < $pages) : ?>
        <a class="pagination__link" href="<?= e($href($page + 1)) ?>" rel="next">Suivant →</a>
    <?php endif; ?>
</nav>
