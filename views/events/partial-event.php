<?php

declare(strict_types=1);

/**
 * Carte d'un événement sur la page publique.
 *
 * @var array<string, mixed> $event
 * @var bool $open
 */

$ranking = $event['ranking'] ?? [];
?>
<article class="card event">
    <div class="event__head">
        <div>
            <span class="badge badge--info"><?= e((string) $event['type_label']) ?></span>
            <?php if ($open) : ?>
                <span class="badge badge--success">En cours</span>
            <?php endif; ?>
            <h3 class="event__title"><?= e((string) $event['title']) ?></h3>
        </div>
        <div class="event__dates muted">
            <?= e(date('d/m/Y H:i', strtotime((string) $event['starts_at']))) ?>
            →
            <?= e(date('d/m/Y H:i', strtotime((string) $event['ends_at']))) ?>
        </div>
    </div>

    <?php if ($event['description'] !== null) : ?>
        <p><?= e((string) $event['description']) ?></p>
    <?php endif; ?>

    <?php if ($ranking !== []) : ?>
        <div class="table">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Membre</th>
                        <th>Score</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($ranking, 0, 3) as $position) : ?>
                        <tr>
                            <td>
                                <?php if ((int) $position['rank'] === 1) : ?>
                                    <span class="event__podium" aria-label="1re place">🥇</span>
                                <?php elseif ((int) $position['rank'] === 2) : ?>
                                    <span class="event__podium" aria-label="2e place">🥈</span>
                                <?php elseif ((int) $position['rank'] === 3) : ?>
                                    <span class="event__podium" aria-label="3e place">🥉</span>
                                <?php else : ?>
                                    <?= (int) $position['rank'] ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $view->include('components.avatar', [
                                    'username' => (string) $position['username'],
                                    'path' => $position['avatar'] !== null ? (string) $position['avatar'] : null,
                                ]) ?>
                                <?= e((string) $position['username']) ?>
                            </td>
                            <td><?= e((string) $position['display']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($open) : ?>
        <p class="muted">Le classement se remplit à mesure que la période avance…</p>
    <?php endif; ?>
</article>
