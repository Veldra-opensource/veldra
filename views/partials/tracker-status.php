<?php

declare(strict_types=1);

/**
 * Voyant d'état du tracker, à gauche de la recherche.
 *
 * L'état est écrit en toutes lettres, pas seulement porté par la couleur :
 * il reste lisible pour qui ne distingue pas le vert du rouge. Le script le
 * revérifie en arrière-plan ; ce rendu n'affiche que le dernier état connu.
 *
 * @var array{online: bool, peers: int, checked_at: int}|null $trackerStatus
 */

$etat = $trackerStatus === null ? 'checking' : ($trackerStatus['online'] ? 'online' : 'offline');

$libelles = [
    'online' => 'Tracker en ligne',
    'offline' => 'Tracker hors ligne',
    'checking' => 'Tracker…',
];

$details = match ($etat) {
    'online' => sprintf(
        'Le tracker fonctionne : vos clients peuvent annoncer. %d pair(s) connecté(s).',
        $trackerStatus['peers'] ?? 0,
    ),
    'offline' => 'Le tracker ne répond pas : les téléchargements et le seed ne sont pas comptés pour le moment.',
    default => 'Vérification de l’état du tracker.',
};
?>
<span class="tracker-status tracker-status--<?= e($etat) ?>" data-tracker-status role="status"
      title="<?= e($details) ?>">
    <span class="tracker-status__dot" aria-hidden="true"></span>
    <span class="tracker-status__label" data-tracker-status-label><?= e($libelles[$etat]) ?></span>
</span>
