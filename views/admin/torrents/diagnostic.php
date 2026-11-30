<?php

declare(strict_types=1);

/**
 * Diagnostic d'essaim d'un torrent.
 *
 * La forme que le tracker voit de ses pairs : rôles, volumes échangés et
 * fraîcheur des annonces. Aucune identité n'est affichée — ni IP, ni port,
 * ni compte — et aucune n'est même transmise par l'API.
 *
 * @var AtlasTorrent\Core\View\View $view
 * @var array<string, mixed> $torrent
 * @var array{statut: string, disponible: bool, torrent: array{seeders: int, leechers: int, peers: int}, peers: list<array{is_seeder: bool, uploaded: int, downloaded: int, left: int, active: bool, last_seen_at: string}>} $swarm
 * @var array{actif: bool, seeders: int, leechers: int, completed: int, trackers: list<array{host: string, ok: bool, seeders: int, leechers: int, completed: int}>}|null $public
 * @var string $csrfToken
 */

use AtlasTorrent\Services\TrackerClient;

$view->extend('layouts.app');
$view->start('content');

$total = $swarm['torrent']['peers'];
$seeders = $swarm['torrent']['seeders'];
$leechers = $swarm['torrent']['leechers'];
$ratio = $total > 0 ? (int) round($seeders / $total * 100) : 0;
?>
<header class="page__header">
    <div>
        <h1 class="page__title">Diagnostic de l'essaim</h1>
        <p class="page__subtitle">
            <a class="page__back" href="/administration/diagnostic">&larr; Un autre torrent</a>
        </p>
    </div>
</header>

<?php if ($swarm['statut'] === TrackerClient::SWARM_INJOIGNABLE) : ?>
    <div class="alert alert--warning" role="alert">
        <p>
            <strong>Le tracker ne répond pas</strong> (en panne, arrêté, ou
            <code>TRACKER_API_URL</code> / <code>TRACKER_API_KEY</code> absents
            du <code>.env</code>).
        </p>
        <p>
            Les compteurs affichés ailleurs sur le site sont ceux enregistrés
            localement lors de la dernière synchronisation ; la forme de
            l'essaim est indisponible tant que le service ne répond pas.
        </p>
    </div>
<?php elseif ($swarm['statut'] === TrackerClient::SWARM_INCONNU) : ?>
    <div class="alert alert--warning" role="alert">
        <p>
            <strong>Le tracker fonctionne, mais il ne connaît pas ce
            torrent.</strong> Personne ne peut donc l'annoncer : tout client
            qui essaie reçoit « torrent inconnu ».
        </p>
        <p>
            Cela arrive lorsqu'un torrent a été publié hors du parcours normal
            (import, insertion directe en base) ou lorsque la base du tracker a
            été perdue depuis sa mise en ligne.
        </p>

        <form class="diagnostic__actions" method="post"
              action="/administration/diagnostic/torrents/<?= e($torrent['id']) ?>/enregistrer">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <button class="button button--primary button--small" type="submit">
                Enregistrer ce torrent auprès du tracker
            </button>
        </form>

        <p class="muted">
            Pour rattraper tout le catalogue d'un coup : <code>php bin/sync-tracker</code>.
        </p>
    </div>
<?php else : ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">
                <?= e($torrent['title']) ?>
                <span class="muted">— n° <?= e($torrent['id']) ?></span>
            </h2>
        </header>

        <p class="muted diagnostic__scope">
            Essaim <strong>Veldra</strong> : les pairs qui s'annoncent
            sur notre tracker, avec leur passkey.
        </p>

        <?php if ($total === 0) : ?>
            <p class="empty__text">
                <?php if ($public !== null) : ?>
                    Aucun pair ne s'annonce sur <em>notre</em> tracker. C'est
                    normal pour un torrent public tant que personne ne l'a
                    récupéré depuis Veldra : son essaim vit sur les
                    trackers d'origine, relevés plus bas.
                <?php else : ?>
                    Aucun pair n'est enregistré pour ce torrent. S'il est actif,
                    c'est peut-être un problème d'annonce (mauvaise passkey,
                    client hors ligne, tracker injoignable).
                <?php endif; ?>
            </p>
        <?php else : ?>
            <div class="stats-grid">
                <?= $view->include('components.stat-card', [
                    'icon' => 'share',
                    'label' => 'Pairs',
                    'value' => (string) $total,
                    'hint' => 'sessions enregistrées',
                ]) ?>
                <?= $view->include('components.stat-card', [
                    'icon' => 'upload',
                    'label' => 'Seeders',
                    'value' => (string) $seeders,
                    'tone' => 'success',
                    'hint' => $ratio . '% de l\'essaim',
                ]) ?>
                <?= $view->include('components.stat-card', [
                    'icon' => 'download',
                    'label' => 'Leechers',
                    'value' => (string) $leechers,
                    'tone' => 'info',
                    'hint' => 'encore à télécharger',
                ]) ?>
            </div>

            <div class="diagnostic__progress">
                <?= $view->include('components.progress', [
                    'label' => 'Part de l\'essaim en train de semer',
                    'value' => $seeders . ' sur ' . $total,
                    'percent' => $ratio,
                    'tone' => 'success',
                ]) ?>
            </div>

            <div class="table">
                <table>
                    <thead>
                    <tr>
                        <th>Rôle</th>
                        <th>Uploadé</th>
                        <th>Téléchargé</th>
                        <th>Reste à recevoir</th>
                        <th>État</th>
                        <th>Dernière annonce</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($swarm['peers'] as $pair) : ?>
                        <tr>
                            <td>
                                <?= $view->include('components.badge', [
                                    'label' => $pair['is_seeder'] ? 'Seedeur' : 'Leecher',
                                    'tone' => $pair['is_seeder'] ? 'success' : 'info',
                                ]) ?>
                            </td>
                            <td><?= e(format_bytes($pair['uploaded'])) ?></td>
                            <td><?= e(format_bytes($pair['downloaded'])) ?></td>
                            <td><?= e(format_bytes($pair['left'])) ?></td>
                            <td>
                                <?= $view->include('components.badge', [
                                    'label' => $pair['active'] ? 'Actif' : 'Périmé',
                                    'tone' => $pair['active'] ? 'success' : 'neutral',
                                ]) ?>
                            </td>
                            <td><?= e($pair['last_seen_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="muted diagnostic__note">
                Volumes échangés depuis le début de la session du pair.
                Aucune identité : ni adresse, ni port, ni compte.
            </p>
        <?php endif; ?>
    </section>

<?php endif; ?>
<?php if ($public !== null) : ?>
    <?php $totalPublic = $public['seeders'] + $public['leechers']; ?>
    <section class="card">
        <header class="card__header">
            <h2 class="card__title">Essaim public</h2>
            <p class="card__subtitle">
                Ce que voient les trackers d'origine du torrent. Un scrape
                ne renvoie que des totaux : il n'existe pas de liste de
                pairs à afficher ici, et rien de nominatif n'est relevé.
            </p>
        </header>

        <div class="stats-grid">
            <?= $view->include('components.stat-card', [
                'icon' => 'upload',
                'label' => 'Seeders',
                'value' => (string) $public['seeders'],
                'tone' => 'success',
                'hint' => 'copies complètes disponibles',
            ]) ?>
            <?= $view->include('components.stat-card', [
                'icon' => 'download',
                'label' => 'Leechers',
                'value' => (string) $public['leechers'],
                'tone' => 'info',
                'hint' => 'en cours de téléchargement',
            ]) ?>
            <?= $view->include('components.stat-card', [
                'icon' => 'check',
                'label' => 'Terminés',
                'value' => (string) $public['completed'],
                'hint' => 'téléchargements achevés',
            ]) ?>
        </div>

        <?php if ($totalPublic === 0) : ?>
            <p class="empty__text">
                Aucun pair relevé sur les trackers d'origine. Le torrent est
                peut-être mort, ou le dernier relevé a échoué — relevez à
                nouveau pour trancher.
            </p>
        <?php endif; ?>

        <?php if ($public['trackers'] !== []) : ?>
            <div class="table">
                <table>
                    <thead>
                    <tr>
                        <th>Tracker d'origine</th>
                        <th>Réponse</th>
                        <th>Seeders</th>
                        <th>Leechers</th>
                        <th>Terminés</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($public['trackers'] as $t) : ?>
                        <tr>
                            <td><?= e($t['host']) ?></td>
                            <td>
                                <?= $view->include('components.badge', [
                                    'label' => $t['ok'] ? 'Répond' : 'Muet',
                                    'tone' => $t['ok'] ? 'success' : 'danger',
                                ]) ?>
                            </td>
                            <td><?= $t['ok'] ? e($t['seeders']) : '—' ?></td>
                            <td><?= $t['ok'] ? e($t['leechers']) : '—' ?></td>
                            <td><?= $t['ok'] ? e($t['completed']) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p class="muted diagnostic__note">
                Seul l'hôte est affiché : l'URL d'annonce complète porte
                souvent une passkey, qui n'a pas à s'afficher à l'écran.
            </p>
        <?php else : ?>
            <p class="muted diagnostic__note">
                Compteurs du dernier relevé automatique. Pour savoir quel
                tracker répond et lequel est muet, relevez maintenant.
            </p>
        <?php endif; ?>

        <form class="diagnostic__actions" method="post"
              action="/administration/diagnostic/torrents/<?= e($torrent['id']) ?>/releves">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <button class="button button--secondary button--small" type="submit">
                Relever les trackers d'origine maintenant
            </button>
        </form>
    </section>
<?php endif; ?>
<?php $view->stop(); ?>
