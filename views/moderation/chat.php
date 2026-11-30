<?php

declare(strict_types=1);

/**
 * Chat interne du staff — interface temps réel.
 *
 * Vue complète avec sidebar de présence, messages en fil continu,
 * indicateurs d'écriture, accusés de lecture et pièces jointes (WebP).
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array<string, mixed>> $messages Messages initiaux (déchiffrés).
 * @var string $search Terme de recherche courant, vide sinon.
 * @var bool $can_delete_any
 * @var int $current_user_id
 * @var int $last_id Dernier ID de message au chargement.
 * @var string $csrfToken
 * @var AtlasTorrent\Models\User|null $currentUser
 */

$view->extend('layouts.app');
$view->start('content');
?>
<header class="chat-header">
    <div class="chat-header__left">
        <h1 class="page__title">Chat du staff</h1>
        <p class="chat-header__subtitle">
            <?= $search === ''
                ? 'Fil en temps réel — '
                    . '<span id="online-count">0</span> en ligne · rétention 14 jours max'
                : e(count($messages)) . ' résultat' . (count($messages) > 1 ? 's' : '')
                    . ' pour « ' . e($search) . ' »'
            ?>
        </p>
    </div>
    <form class="chat-header__search" method="get" action="/moderation/chat" role="search">
        <input class="field__input chat-header__search-input" type="search" name="q"
               value="<?= e($search) ?>" maxlength="100" placeholder="Chercher dans le fil…">
        <button class="button button--primary button--small" type="submit">Rechercher</button>
    </form>
</header>

<?php if ($search !== '') : ?>
    <p class="chat-header__reset">
        <a href="/moderation/chat">← Retour au fil</a>
    </p>
<?php endif; ?>

<div class="staff-chat" id="staff-chat"
     data-poll-url="/moderation/chat/poll"
     data-send-url="/moderation/chat"
     data-typing-url="/moderation/chat/typing"
     data-read-url="/moderation/chat/read"
     data-delete-url="/moderation/chat"
     data-image-base="/moderation/chat/image"
     data-csrf="<?= e($csrfToken) ?>"
     data-user-id="<?= $current_user_id ?>"
     data-last-id="<?= $last_id ?>"
     data-notes-url="/moderation/notes">

    <!-- Sidebar : membres en ligne -->
    <aside class="staff-chat__sidebar" id="sidebar">
        <div class="staff-chat__sidebar-header">
            <h2 class="staff-chat__sidebar-title">
                <?= $view->include('components.icon', ['name' => 'users', 'class' => 'staff-chat__sidebar-icon']) ?>
                En ligne
                <span class="staff-chat__sidebar-count" id="sidebar-count">0</span>
            </h2>
        </div>
        <ul class="staff-chat__online" id="online-list"></ul>
    </aside>

    <!-- Zone principale -->
    <main class="staff-chat__main">
        <div class="staff-chat__messages" id="messages" role="log" aria-live="polite" aria-label="Messages du chat">
            <?php if ($messages === []) : ?>
                <div class="staff-chat__empty" id="chat-empty">
                    <?= $view->include('components.icon', ['name' => 'message', 'class' => 'staff-chat__empty-icon']) ?>
                    <p class="staff-chat__empty-title">Rien pour l'instant</p>
                    <p class="staff-chat__empty-text">Le premier message ouvrira le fil.</p>
                </div>
            <?php else : ?>
                <?php $prevAuthor = 0; ?>
                <?php foreach ($messages as $message) : ?>
                    <?php
                    $isOwn = (int) $message['author_id'] === $current_user_id;
                    $isGrouped = (int) $message['author_id'] === $prevAuthor;
                    $prevAuthor = (int) $message['author_id'];
                    $attachments = $message['attachments'] ?? [];
                    ?>
                    <article class="chat-msg <?= $isOwn ? 'chat-msg--own' : '' ?> <?= $isGrouped && !$isOwn ? 'chat-msg--grouped' : '' ?>"
                             id="msg-<?= e((string) $message['id']) ?>"
                             data-id="<?= e((string) $message['id']) ?>"
                             data-author="<?= e((string) $message['author_id']) ?>">
                        <?php if (!$isGrouped || $isOwn) : ?>
                            <div class="chat-msg__avatar">
                                <?= $view->include('components.avatar', [
                                    'username' => (string) $message['author_name'],
                                    'path' => null,
                                    'size' => null,
                                ]) ?>
                            </div>
                        <?php endif; ?>
                        <div class="chat-msg__body">
                            <?php if (!$isGrouped || $isOwn) : ?>
                                <header class="chat-msg__head">
                                    <span class="chat-msg__author"><?= e((string) $message['author_name']) ?></span>
                                    <time class="chat-msg__time" datetime="<?= e((string) $message['created_at']) ?>"><?= e(relative_time((string) $message['created_at'])) ?></time>
                                </header>
                            <?php endif; ?>
                            <?php if ((string) $message['content'] !== '📷') : ?>
                                <div class="chat-msg__text"><?= nl2br(e((string) $message['content'])) ?></div>
                            <?php endif; ?>
                            <?php if ($attachments !== []) : ?>
                                <div class="chat-msg__images">
                                    <?php foreach ($attachments as $attachment) : ?>
                                        <a href="/moderation/chat/image/<?= e((string) $attachment['filename']) ?>"
                                           class="chat-msg__image-link" target="_blank" rel="noopener">
                                            <img class="chat-msg__image"
                                                 src="/moderation/chat/image/<?= e((string) $attachment['filename']) ?>"
                                                 alt="Image partagée"
                                                 loading="lazy">
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($isOwn) : ?>
                                <span class="chat-msg__read" data-msg-id="<?= e((string) $message['id']) ?>"></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($can_delete_any || $isOwn) : ?>
                            <button class="chat-msg__delete" type="button"
                                    data-msg-id="<?= e((string) $message['id']) ?>"
                                    title="Supprimer ce message"
                                    aria-label="Supprimer ce message">✕</button>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Indicateur d'écriture -->
        <div class="staff-chat__typing" id="typing-indicator" aria-live="polite"></div>

        <!-- Zone de saisie -->
        <form class="staff-chat__input" id="chat-form" action="/moderation/chat" method="post" enctype="multipart/form-data">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <label class="staff-chat__attach" for="chat-file" title="Joindre une image" aria-label="Joindre une image">
                <?= $view->include('components.icon', ['name' => 'image', 'class' => 'staff-chat__attach-icon']) ?>
                <input type="file" id="chat-file" name="attachment" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
            </label>
            <div class="staff-chat__input-main">
                <div class="staff-chat__preview" id="chat-preview" hidden></div>
                <textarea class="field__input staff-chat__textarea" id="chat-input"
                          name="content" rows="1" maxlength="2000"
                          placeholder="Écrire un message au staff…"
                          aria-label="Votre message"></textarea>
            </div>
            <button class="button button--primary staff-chat__send" type="submit" id="chat-send"
                    title="Envoyer (Entrée)">
                <?= $view->include('components.icon', ['name' => 'upload', 'class' => 'staff-chat__send-icon']) ?>
            </button>
        </form>
    </main>

    <!-- Panneau notes : post-it partagés du staff -->
    <aside class="staff-chat__notes" id="notes-panel">
        <div class="staff-chat__sidebar-header">
            <h2 class="staff-chat__sidebar-title">
                <?= $view->include('components.icon', ['name' => 'book', 'class' => 'staff-chat__sidebar-icon']) ?>
                Notes
            </h2>
        </div>

        <form class="staff-notes__form" id="note-form" method="post" action="/moderation/notes">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <input class="field__input staff-notes__title" type="text" name="title"
                   maxlength="190" placeholder="Titre" aria-label="Titre de la note">
            <textarea class="field__input staff-notes__content" name="content"
                      rows="2" maxlength="5000" placeholder="Note rapide…"
                      aria-label="Contenu de la note"></textarea>
            <button class="button button--primary button--small staff-notes__submit" type="submit">
                Épingler
            </button>
        </form>

        <ul class="staff-notes__list" id="notes-list">
            <?php foreach ($notes as $note) : ?>
                <li class="staff-note staff-note--<?= e((string) $note['color']) ?>"
                    data-id="<?= e((string) $note['id']) ?>">
                    <a href="/moderation/notes/<?= e((string) $note['id']) ?>" class="staff-note__link">
                        <h3 class="staff-note__title"><?= e((string) $note['title']) ?></h3>
                        <p class="staff-note__preview"><?= e(mb_substr(trim((string) $note['content']), 0, 120)) ?></p>
                        <p class="staff-note__meta">
                            <?= e((string) ($note['author_name'] ?? 'Inconnu')) ?>
                            · <?= e(relative_time((string) $note['updated_at'])) ?>
                        </p>
                    </a>
                    <button class="staff-note__delete" type="button"
                            data-note-id="<?= e((string) $note['id']) ?>"
                            aria-label="Supprimer cette note"
                            title="Supprimer">✕</button>
                </li>
            <?php endforeach; ?>
        </ul>
    </aside>
</div>
<?php $view->stop(); ?>
<?php $view->start('scripts'); ?>
    <script src="/assets/js/staff-chat.js" defer></script>
<?php $view->stop(); ?>
