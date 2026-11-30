# Veldra — Architecture

## Philosophie

L'architecture est le cœur du projet.

Chaque fonctionnalité doit pouvoir évoluer sans impacter les autres.

Aucun composant ne doit dépendre directement d'un autre si cela peut être évité.

Favoriser un faible couplage et une forte cohésion.

Chaque module possède une responsabilité unique.

Respecter SOLID, DRY, KISS et PSR-12.

---

## Structure

Le projet doit être organisé de manière modulaire.

Exemple :

```
app/
    Controllers/
    Core/            (micro-framework maison : Routing, Http, Database, View,
                      Session, Security, Cache, Validation, Log, Scheduler…)
    Middleware/
    Models/
    Repositories/
    Services/
    Support/
    Tasks/           (tâches cron)
    Validators/
    Helpers/
```

Les vues :

```
views/
    layouts/         (ossatures app.php, auth.php)
    partials/        (fragments partagés : sidebar, topbar…)
    components/      (icônes, encarts d'aide…)
    home/  dashboard/  torrents/  forum/  messages/  notifications/
    settings/  profile/  ratio/  favorites/  rewards/  rankings/
    teams/  wiki/  events/  shop/  games/  donation/  announcements/
    search/  reports/  warnings/  moderation/  staff/  admin/  users/
    auth/  errors/
```

Les ressources :

```
public/
    assets/
        css/
        js/
        fonts/
        images/
        icons/
        videos/
        sounds/
```

---

## MVC

Ne jamais mélanger :

- HTML
- SQL
- logique métier
- logique d'affichage

Les vues affichent.

Les contrôleurs orchestrent.

Les services exécutent la logique.

Les repositories communiquent avec la base.

Les modèles représentent les données.

---

## Dépendances

Toujours injecter les dépendances.

Éviter les variables globales.

Éviter les singletons lorsque ce n'est pas indispensable.

---

## Réutilisation

Créer des composants réutilisables.

Un composant ne doit jamais être dupliqué.

Avant de créer une nouvelle fonction :

- vérifier si elle existe
- vérifier si un composant similaire existe

---

## Configuration

Toutes les configurations doivent être centralisées.

Jamais de valeurs codées en dur.

Utiliser un système de configuration global.

---

## Journalisation

Créer un système de logs centralisé.

Toutes les erreurs doivent être enregistrées.

Toutes les actions importantes doivent être historisées.

---

## Évolutivité

Le projet doit pouvoir accueillir de nouveaux modules sans modification majeure.

Tout nouveau module doit respecter la même architecture.

Le projet doit rester maintenable pendant plusieurs années.
