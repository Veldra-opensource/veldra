<?php

declare(strict_types=1);

/**
 * Boîte de réception : échanges privés à gauche, groupes à droite.
 *
 * Une seule boîte, deux colonnes : un message à deux et une discussion de
 * groupe ne se lisent pas de la même façon, mais les mélanger dans une liste
 * unique obligerait à trier visuellement à chaque coup d'œil.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{direct: array<string, mixed>, group: array<string, mixed>} $lists
 * @var bool $archived
 * @var string $csrfToken
 * @var callable(string): bool $can
 */

$view->extend('layouts.app');
$view->start('content');

$baseUrl = $archived ? '/messages/archives' : '/messages';
$total = $lists['direct']['total'] + $lists['group']['total'];
$search = $search ?? null;
?>
<nav class="breadcrumb" aria-label="Fil d'Ariane">
    <a class="breadcrumb__link" href="/messages">Messages</a>
    <span class="breadcrumb__sep" aria-hidden="true">›</span>
    <span class="breadcrumb__current"><?= $archived ? 'Archives' : 'Boîte de réception' ?></span>
</nav>

<header class="page__header">
    <div>
        <h1 class="page__title"><?= $archived ? 'Messages archivés' : 'Messages' ?></h1>
        <p class="page__subtitle"><?= e($total) ?> conversation<?= $total > 1 ? 's' : '' ?></p>
    </div>

    <a class="button button--primary" href="/messages/nouveau">Nouveau message</a>
</header>

<?php // Barre de recherche dans les conversations : ne s'affiche que sur la
      // boîte de réception (pas sur les archives). ?>
<?php if (!$archived) : ?>
<form class="message-search" method="get" action="/messages" role="search">
    <label class="sr-only" for="message-search-input">Rechercher dans les messages</label>
    <input class="field__input message-search__input" id="message-search-input" type="search"
           name="q" value="<?= e($search['query'] ?? '') ?>"
           placeholder="Rechercher dans vos messages…" autocomplete="off">
    <button class="button button--primary button--small" type="submit">
        <?= $view->include('components.icon', ['name' => 'search', 'class' => 'button__icon']) ?>
        Rechercher
    </button>
    <?php if ($search !== null) : ?>
        <a class="button button--ghost button--small" href="/messages">Effacer</a>
    <?php endif; ?>
</form>
<?php endif; ?>

<?php // Résultats de recherche : remplacent les deux colonnes quand une
      // recherche est active. ?>
<?php if ($search !== null) : ?>
    <section class="card">
        <h2 class="card__title">
            Résultats pour « <?= e($search['query']) ?> »
            (<?= e($search['total']) ?>)
        </h2>

        <?php if ($search['items'] === []) : ?>
            <p class="torrent-detail__muted">Aucun message ne correspond à votre recherche.</p>
        <?php else : ?>
            <ul class="search-results">
                <?php foreach ($search['items'] as $result) : ?>
                    <li class="search-results__item">
                        <a class="search-results__link" href="/messages/<?= e($result['conversation_id']) ?>">
                            <div class="search-results__head">
                                <strong class="search-results__subject">
                                    <?= e($result['subject'] !== '' ? $result['subject'] : 'Conversation') ?>
                                </strong>
                                <span class="search-results__meta">
                                    <?= e($result['sender_name']) ?> ·
                                    <?= e(relative_time((string) $result['created_at'])) ?>
                                </span>
                            </div>
                            <p class="search-results__preview"><?= e($result['preview']) ?></p>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php else: ?>

<nav class="tabs" aria-label="Filtres de messagerie">
    <a class="tabs__link<?= !$archived ? ' tabs__link--active' : '' ?>"
       aria-current="<?= $archived ? 'false' : 'page' ?>" href="/messages">
        Boîte de réception
    </a>
    <a class="tabs__link<?= $archived ? ' tabs__link--active' : '' ?>"
       aria-current="<?= $archived ? 'page' : 'false' ?>" href="/messages/archives">
        Archives
    </a>
</nav>

<div class="inbox">
    <?= $view->include('messages.partials.conversation-list', [
        'list' => $lists['direct'],
        'title' => 'Conversations privées',
        'icon' => 'message',
        'pageParam' => 'pd',
        'baseUrl' => $baseUrl,
        'archived' => $archived,
        'emptyText' => $archived
            ? 'Vos échanges privés archivés apparaîtront ici.'
            : 'Écrivez à un membre pour lancer une conversation.',
    ]) ?>

    <?= $view->include('messages.partials.conversation-list', [
        'list' => $lists['group'],
        'title' => 'Groupes',
        'icon' => 'users',
        'pageParam' => 'pg',
        'baseUrl' => $baseUrl,
        'archived' => $archived,
        'emptyText' => $archived
            ? 'Vos groupes archivés apparaîtront ici.'
            : 'Ajoutez un membre à une conversation pour créer un groupe.',
    ]) ?>
</div>
<?php endif; ?>
<?php $view->stop(); ?>
