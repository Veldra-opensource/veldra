# AGENTS.md — Règles de développement Veldra

Ce fichier est chargé automatiquement au début de chaque session. Il fait autorité sur la manière de coder dans ce dépôt.

## Documents de référence

Consulter avant d'écrire du code. En cas de conflit, le document spécialisé l'emporte sur les règles générales.

| Fichier | Autorité sur |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Structure, couches, dépendances |
| [FEATURES.md](FEATURES.md) | Périmètre fonctionnel |
| [DATABASE.md](DATABASE.md) | Rôles et permissions |
| [SECURITY.md](SECURITY.md) | Sécurité et vie privée |
| [ANTI_ABUSE.md](ANTI_ABUSE.md) | Sanctions et trust score |
| [TRACKER_ENGINE.md](TRACKER_ENGINE.md) | Moteur BitTorrent |
| [UI.md](UI.md) | Interface et composants |

## Stack

PHP 8.3+ (cible 8.4, environnement de dev en 8.3 — ne pas utiliser de syntaxe exclusive à 8.4), MySQL/MariaDB, HTML5, CSS3, JavaScript ES2024. Aucun framework : le Core est maison, sous `app/Core/`.

## Méthode pour chaque fonctionnalité

1. Expliquer ce qui va être créé.
2. Vérifier l'impact sur l'architecture existante.
3. Créer les fichiers nécessaires.
4. Tester.
5. Vérifier la sécurité.
6. Documenter.

## Avant de créer un fichier

1. Vérifier qu'il n'existe pas déjà.
2. Vérifier qu'une fonction ou un composant similaire n'existe pas.
3. Réutiliser le code existant.
4. Éviter toute duplication.

## Règles de code

- SOLID, DRY, KISS, YAGNI, PSR-12.
- `declare(strict_types=1);` en tête de chaque fichier PHP.
- Types explicites sur tous les paramètres et retours.
- Injection de dépendances — pas de variable globale, pas de singleton sauf nécessité.
- Un fichier = une responsabilité. Si un fichier dépasse ~300 lignes, le découper.
- Commentaires uniquement quand le *pourquoi* n'est pas évident. Le *quoi* doit se lire dans le code.
- Les classes importantes portent un docblock expliquant leur rôle.

## Séparation des couches

Les vues affichent. Les contrôleurs orchestrent. Les services exécutent la logique métier. Les repositories accèdent aux données. Les modèles représentent les données.

Un contrôleur ne contient jamais de SQL ni de logique métier. Une vue ne contient jamais de SQL ni d'appel à un service.

## Sécurité — non négociable

- Requêtes préparées uniquement, jamais de concaténation SQL.
- Toute sortie échappée (`e()` dans les vues).
- Token CSRF sur tout formulaire mutant.
- Toute validation refaite côté serveur, quelle que soit la validation client.
- Mots de passe et codes secrets en Argon2id, jamais en clair, jamais en log.
- Aucun secret dans le code ni dans Git — tout passe par `.env`.

## Vie privée — Zero Log

Ne jamais enregistrer d'IP, d'historique de navigation, de recherche, de torrent consulté, ni aucune donnée comportementale. Les logs sont **techniques uniquement** (erreurs PHP, SQL, système) et ne doivent contenir ni pseudo ni contenu utilisateur.

Les compteurs agrégés par utilisateur (upload/download cumulés, temps de seed, ancienneté) sont autorisés : ils sont nécessaires au ratio et au trust score, et ne constituent pas un historique.

## Interdictions

❌ CSS inline ou `<style>` — tout dans `public/assets/css/`
❌ JavaScript inline — tout dans `public/assets/js/`
❌ SQL dans les vues ou les contrôleurs
❌ Concaténation SQL
❌ Couleurs codées en dur — variables CSS uniquement
❌ Fonctions dupliquées
❌ Fichiers de plusieurs milliers de lignes
❌ Variables globales inutiles
❌ Secrets dans le code

## Séparation Web / Tracker

`tracker/` est un service indépendant avec sa propre base (`atlas_tracker`) et son propre cycle de vie. Le web ne l'appelle que par API interne authentifiée. Ne jamais créer de dépendance directe entre les deux, ni d'accès croisé aux bases.
