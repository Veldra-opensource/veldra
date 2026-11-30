<?php

declare(strict_types=1);

/**
 * Cloche de notifications.
 *
 * La liste est chargée par le middleware ShareNotifications (compteur + dernières
 * notifications) ; chaque entrée renvoie vers /notifications/{id}/lire, qui
 * marque la notification comme lue avant de rediriger vers le contenu.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<int, array{id: int, title: string, url: string, is_read: bool, created_at: string}> $notifications
 * @var int $notificationCount
 */

$notifications ??= [];
$notificationCount ??= 0;
$typeIcons = [
    'forum.reply' => 'message',
    'forum.mention' => 'bell',
    'message' => 'inbox',
    'announcement' => 'megaphone',
];
?>
<div class="dropdown-host" data-component="dropdown">
    <button
        class="bell"
        type="button"
        aria-haspopup="menu"
        aria-expanded="false"
        aria-label="Notifications<?= $notificationCount > 0 ? ' (' . $notificationCount . ' non lues)' : '' ?>"
        data-dropdown-trigger
    >
        <?= $view->include('components.icon', ['name' => 'bell', 'class' => 'bell__icon']) ?>
        <?php if ($notificationCount > 0) : ?>
            <span class="bell__count"><?= e($notificationCount) ?></span>
        <?php endif; ?>
    </button>

    <div class="dropdown dropdown--notifications" role="menu" data-dropdown-panel hidden>
        <div class="dropdown__header">
            <strong>Notifications</strong>
            <?php if ($notificationCount > 0) : ?>
                <a class="dropdown__action" href="/notifications">Tout voir</a>
            <?php endif; ?>
        </div>

        <?php if ($notifications === []) : ?>
            <?= $view->include('components.empty', [
                'icon' => 'inbox',
                'title' => 'Rien de neuf',
                'text' => 'Vos réponses de forum, messages et récompenses apparaîtront ici.',
            ]) ?>
        <?php else : ?>
            <?php foreach ($notifications as $notification) : ?>
                <div class="dropdown__row" data-notification="<?= e($notification['id']) ?>">
                    <a
                        class="dropdown__item<?= $notification['is_read'] ? ' dropdown__item--read' : '' ?>"
                        role="menuitem"
                        href="/notifications/<?= e($notification['id']) ?>/lire"
                    >
                        <span class="dropdown__item-icon" aria-hidden="true">
                            <?= $view->include('components.icon', [
                                'name' => $typeIcons[$notification['type']] ?? 'bell',
                            ]) ?>
                        </span>
                        <span class="dropdown__item-text">
                            <span><?= e($notification['title']) ?></span>
                            <span class="dropdown__item-time"><?= e(relative_time($notification['created_at'])) ?></span>
                        </span>
                    </a>

                    <?php if (!$notification['is_read']) : ?>
                        <button
                            class="notification__check dropdown__check"
                            type="button"
                            data-mark-read="/notifications/<?= e($notification['id']) ?>/marquer-lu"
                            data-tooltip="Marquer comme lu"
                            data-tooltip-align="start"
                            aria-label="Marquer cette notification comme lue">
                            <?= $view->include('components.icon', ['name' => 'check']) ?>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
