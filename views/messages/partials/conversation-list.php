<?php

declare(strict_types=1);

/**
 * Colonne de conversations : échanges privés ou groupes.
 *
 * Le même partiel sert aux deux colonnes ; seuls le titre, l'icône et le
 * paramètre de pagination changent. Écrire deux listes presque identiques
 * aurait garanti qu'elles divergent.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array{items: array<int, array<string, mixed>>, page: int, pages: int, total: int} $list
 * @var string $title
 * @var string $icon
 * @var string $pageParam  Paramètre de pagination propre à cette colonne.
 * @var string $baseUrl
 * @var string $emptyText
 * @var bool $archived
 * @var string $csrfToken
 */
?>
<section class="inbox__column">
    <header class="inbox__head">
        <h2 class="inbox__title">
            <?= $view->include('components.icon', ['name' => $icon, 'class' => 'inbox__icon']) ?>
            <?= e($title) ?>
        </h2>
        <span class="inbox__count"><?= e($list['total']) ?></span>
    </header>

    <?php if ($list['items'] === []) : ?>
        <?= $view->include('components.empty', [
            'icon' => $icon,
            'title' => 'Aucune conversation',
            'text' => $emptyText,
        ]) ?>
    <?php else : ?>
        <ul class="conversation-list">
            <?php foreach ($list['items'] as $row) : ?>
                <?php
                $isGroup = (string) $row['type'] === 'group';
                $participants = (string) $row['partner_names'];

                // Sans nom donné, un groupe s'identifie par ses participants.
                $label = $row['subject'] !== ''
                    ? (string) $row['subject']
                    : ($participants !== '' ? $participants : 'Conversation');

                $unread = (int) ($row['unread_count'] ?? 0);
                $epinglee = ($row['pinned_at'] ?? null) !== null;
                ?>
                <li class="conversation-row<?= $unread > 0 ? ' conversation-row--unread' : '' ?><?= $epinglee ? ' conversation-row--pinned' : '' ?>">
                    <a class="conversation-row__link" href="/messages/<?= e($row['conversation_id']) ?>">
                        <?php if ($isGroup) : ?>
                            <span class="conversation-row__group" aria-hidden="true">
                                <?= $view->include('components.icon', ['name' => 'users']) ?>
                            </span>
                        <?php else : ?>
                            <?= $view->include('components.avatar', [
                                'username' => $participants !== '' ? $participants : '?',
                                'path' => $row['partner_avatar'] !== null ? (string) $row['partner_avatar'] : null,
                                'size' => 'md',
                            ]) ?>
                        <?php endif; ?>

                        <div class="conversation-row__main">
                            <div class="conversation-row__head">
                                <strong class="conversation-row__subject"><?= e($label) ?></strong>
                                <span class="conversation-row__meta">
                                    <?= $row['last_message_at'] !== null ? e(relative_time($row['last_message_at'])) : '' ?>
                                </span>
                            </div>

                            <?php if ($isGroup) : ?>
                                <p class="conversation-row__members">
                                    <?= e($row['member_count']) ?> membres<?= $participants !== '' ? ' · ' . e($participants) : '' ?>
                                </p>
                            <?php endif; ?>

                            <div class="conversation-row__foot">
                                <span class="conversation-row__preview">
                                    <?= $row['preview'] !== '' ? e($row['preview']) : 'Aucun message' ?>
                                </span>
                                <?php if ($unread > 0) : ?>
                                    <span class="badge badge--accent"><?= e($unread) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>

                    <div class="conversation-row__actions">
                        <?php if (!$archived) : ?>
                            <form method="post" action="/messages/<?= e($row['conversation_id']) ?>/epingler">
                                <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="etat" value="<?= $epinglee ? 'off' : 'on' ?>">
                                <button class="button button--ghost button--small" type="submit"
                                        title="<?= $epinglee ? 'Détacher' : 'Épingler en tête' ?>">
                                    <?= $view->include('components.icon', ['name' => 'pin', 'class' => 'button__icon']) ?>
                                </button>
                            </form>

                            <?php if ($unread === 0) : ?>
                                <form method="post" action="/messages/<?= e($row['conversation_id']) ?>/non-lu">
                                    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                                    <button class="button button--ghost button--small" type="submit"
                                            title="Marquer comme non lue">Non lue</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>

                        <form method="post" action="/messages/<?= e($row['conversation_id']) ?>/<?= $archived ? 'desarchiver' : 'archiver' ?>">
                            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                            <button class="button button--ghost button--small" type="submit">
                                <?= $archived ? 'Restaurer' : 'Archiver' ?>
                            </button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($list['pages'] > 1) : ?>
            <?= $view->include('components.pagination', [
                'url' => $baseUrl,
                'page' => $list['page'],
                'pages' => $list['pages'],
                'parameter' => $pageParam,
            ]) ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
