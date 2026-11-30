# Veldra — DATABASE.md

## Configuration

Le projet utilise **deux bases de données MariaDB distinctes**, isolées :

| Base | Utilisation | Compte |
|------|-------------|--------|
| `atlas_web` | Application PHP (web) | `atlas_app` (lecture/écriture) |
| `atlas_web` | Migrations (DDL) | `atlas_migrator` (CREATE/ALTER) |
| `atlas_tracker` | Tracker BitTorrent (service séparé) | `atlas_tracker` |

### Connexion PHP (application)

```php
// config/database.php
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=atlas_web
DB_USERNAME=atlas_app
DB_PASSWORD=                // vide (auth_socket)
```

```php
// config/database.php → connections.web
$config = [
    'host'     => Env::get('DB_HOST', '127.0.0.1'),
    'port'     => (int) Env::get('DB_PORT', 3306),
    'database' => Env::get('DB_DATABASE', 'atlas_web'),
    'username' => Env::get('DB_USERNAME', 'atlas_app'),
    'password' => Env::get('DB_PASSWORD', ''),
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',
    'timeout'  => 5,
];
```

### Connexion migrations (CLI uniquement)

```php
// config/database.php → connections.migration
DB_MIGRATION_USERNAME=atlas_migrator
DB_MIGRATION_PASSWORD=
```

Les migrations s'exécutent en ligne de commande :

```bash
php database/migrate.php        # applique les migrations en attente
php database/migrate.php --status  # état de chaque migration
php database/migrate.php --rollback # annule le dernier lot
```

### Création de la base (fresh install)

```sql
CREATE DATABASE atlas_web CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'atlas_app'@'localhost' IDENTIFIED BY '';
CREATE USER IF NOT EXISTS 'atlas_app'@'127.0.0.1' IDENTIFIED BY '';
CREATE USER IF NOT EXISTS 'atlas_migrator'@'localhost' IDENTIFIED BY '';
CREATE USER IF NOT EXISTS 'atlas_migrator'@'127.0.0.1' IDENTIFIED BY '';
GRANT ALL PRIVILEGES ON atlas_web.* TO 'atlas_app'@'localhost';
GRANT ALL PRIVILEGES ON atlas_web.* TO 'atlas_app'@'127.0.0.1';
GRANT ALL PRIVILEGES ON atlas_web.* TO 'atlas_migrator'@'localhost';
GRANT ALL PRIVILEGES ON atlas_web.* TO 'atlas_migrator'@'127.0.0.1';
FLUSH PRIVILEGES;
```

> **Note** : `atlas_app` utilise `auth_socket` (connexion via l'utilisateur système MySQL).
> Si une connexion TCP par mot de passe est nécessaire, remplacer par :
> ```sql
> ALTER USER 'atlas_app'@'localhost' IDENTIFIED VIA mysql_native_password USING 'mot_de_passe';
> ```

### Tracker BitTorrent (service séparé)

Le tracker (`tracker/`) possède sa propre base `atlas_tracker` et son propre cycle de
vie. Le web ne l'appelle **jamais** directement — uniquement par API interne
authentifiée. Aucune jointure croisée entre les deux bases.

```php
// tracker/.env
DB_HOST=127.0.0.1
DB_PORT=3306          # mismo puerto que el web
DB_DATABASE=atlas_tracker
DB_USERNAME=atlas_tracker_app
DB_PASSWORD=           # vacío (auth_socket)
```

```sql
-- Création des utilisateurs tracker
CREATE DATABASE atlas_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'atlas_tracker_app'@'localhost' IDENTIFIED BY '';
CREATE USER IF NOT EXISTS 'atlas_tracker_migrator'@'localhost' IDENTIFIED BY '';
GRANT ALL PRIVILEGES ON atlas_tracker.* TO 'atlas_tracker_app'@'localhost';
GRANT ALL PRIVILEGES ON atlas_tracker.* TO 'atlas_tracker_migrator'@'localhost';
FLUSH PRIVILEGES;
```

Migrations du tracker :

```bash
php tracker/bin/migrate.php    # applique les migrations atlas_tracker
```

---

## Système de rôles et permissions

### Objectif

Créer un système de rôles complet, flexible et évolutif.

Les rôles ne doivent pas être codés en dur.

Chaque rôle doit pouvoir :

- avoir ses propres permissions
- être modifié depuis l'administration
- recevoir ou perdre des droits dynamiquement
- être combiné avec des permissions spécifiques

---

## Table `roles`

```sql
roles

id
name
display_name
description
color
priority
level
is_staff
is_system
created_at
updated_at
```

---

## Rôles utilisateurs

### 1. Visiteur

Utilisateur non connecté.

Permissions :

- voir la page connexion
- voir les informations publiques autorisées

Aucun accès au contenu privé.

### 2. Nouveau membre

Compte récemment créé.

Permissions limitées :

- consulter les torrents
- télécharger
- participer au forum selon règles
- envoyer messages selon restrictions

Limitations possibles :

- pas d'upload
- pas d'invitation
- pas de vote

### 3. Membre

Utilisateur normal validé.

Permissions :

- télécharger
- uploader selon conditions
- participer au forum
- créer des sujets
- envoyer messages privés
- recevoir récompenses

### 4. Membre confirmé

Membre avec ancienneté ou activité suffisante.

Permissions supplémentaires :

- plus de liberté forum
- upload amélioré
- accès fonctionnalités avancées
- meilleure visibilité

### 5. Power User

Utilisateur expérimenté.

Critères possibles :

- ancienneté
- ratio élevé
- bonne réputation
- activité importante

Permissions :

- upload prioritaire
- accès statistiques avancées
- avantages communautaires

### 6. Uploader

Utilisateur spécialisé dans l'ajout de contenu.

Permissions :

- création torrents
- modification de ses torrents
- gestion descriptions
- ajout métadonnées
- accès outils upload

### 7. Super Uploader

Uploader reconnu.

Permissions :

- validation contenu
- upload prioritaire
- outils avancés
- accès statistiques upload

---

## Équipe communautaire

### 8. Animateur

Responsable de la communauté.

Permissions :

- organiser événements
- gérer annonces communautaires
- animer forum

### 9. Support

Aide les utilisateurs.

Permissions :

- répondre aux demandes
- consulter problèmes utilisateurs
- assistance compte

### 10. Modérateur Forum

Responsable du forum.

Permissions :

- modifier messages
- déplacer sujets
- fermer sujets
- supprimer contenu non conforme
- gérer signalements forum

### 11. Modérateur Torrent

Responsable du contenu torrent.

Permissions :

- vérifier torrents
- modifier catégories
- corriger informations
- supprimer torrents invalides

### 12. Modérateur Global

Gestion complète de la modération.

Permissions :

- forum
- torrents
- utilisateurs
- signalements

Pas d'accès aux paramètres système.

---

## Équipe technique

### 13. Développeur

Accès technique limité.

Permissions :

- maintenance
- tests
- outils développement

Interdiction :

- accès données privées inutiles

### 14. Administrateur

Gestion complète du site.

Permissions :

- gestion utilisateurs
- gestion rôles
- configuration
- maintenance
- statistiques générales

### 15. Administrateur Principal

Responsable du système.

Permissions :

- toutes permissions
- gestion infrastructure
- gestion administrateurs
- suppression définitive des comptes de rang inférieur depuis leur dossier, après confirmation du pseudo par l’administrateur principal connecté

### 16. Propriétaire

Rôle ultime.

Permissions :

- toutes les permissions
- modification système complète

Ce rôle doit être unique.

---

## Rôles spéciaux

### VIP

Récompense communautaire.

Permissions personnalisables. Exemples :

- badge spécial
- avantages cosmétiques
- accès anticipé fonctionnalités

### Donateur

Optionnel.

Ne donne aucun avantage injuste. Uniquement :

- badge
- reconnaissance
- cosmétique

### Banni

Compte bloqué.

Permissions : aucune

### Compte suspendu

Restriction temporaire.

Permissions limitées.

---

## Système de permissions

Créer une table :

```sql
permissions

id
name
description
module
```

Exemples :

```
torrent.view
torrent.upload
torrent.delete
forum.create
forum.moderate
user.edit
user.ban
admin.settings
```

### Liaison rôles / permissions

```sql
role_permissions

id
role_id
permission_id
```

### Permissions multiples

Un utilisateur peut recevoir :

- un rôle principal
- des rôles secondaires
- des permissions individuelles

```sql
user_roles

id
user_id
role_id
```

```sql
user_permissions

id
user_id
permission_id
```

---

## Priorité des rôles

Chaque rôle possède : `priority`

Exemple :

```
Propriétaire       1000
Admin               900
Modérateur Global   700
Modérateur          600
Uploader            300
Power User          200
Membre              100
Nouveau membre       50
```

---

## Règles importantes

Un rôle inférieur ne peut jamais modifier un rôle supérieur.

Un administrateur ne peut pas modifier un propriétaire.

Toutes les modifications de permissions doivent être protégées.

Les permissions doivent être vérifiées côté serveur uniquement.

---

## Points bonus

Monnaie interne gagnée en seedant (FEATURES.md), détenue dans `users.bonus_points` et justifiée par le registre `bonus_events`.

Chaque mouvement est une ligne :

```
bonus_events
id          -- identifiant
user_id     -- bénéficiaire (FK users, CASCADE)
delta       -- gain (positif) ou dépense (négatif), DECIMAL(14,2)
reason      -- "seed" | "spend" | "admin"
subject_type / subject_id -- objet concerné ; pour "seed", subject_id est le
                            temps de seed (secondes) qui a justifié le gain
created_at
```

`users.bonus_points` n'est qu'un cache, recalculable depuis la somme de ces lignes.

Gain de seed (appliqué par `bin/sync-stats`) :

- calculé sur le temps de seed *ajouté* depuis la dernière base enregistrée (l'unicité rend le gain idempotent : rejouer la synchronisation ne rapporte rien) ;
- taux : `bonus.seed_rate_per_hour` points par heure ;
- multiplié par `1 + min(réputation, bonus.reputation_cap) / 100` ;
- aucun gain pour un compte restreint (`restriction_level > 0`).

Dépense : conversion des points en upload crédité (`BonusService::purchaseRatio`).

- le coût est `bonus.points_per_gb` points par giga-octet ;
- la ligne `reason = "spend"`, `subject_type = "ratio"` débite le registre, puis `users.bonus_points` est réaligné ;
- l'upload crédité va dans `users.credited_upload` : compteur séparé, qui s'ajoute à l'upload réel pour le ratio mais ne s'écrase jamais lors d'une synchronisation du tracker ;
- l'opération est atomique : la ligne du compte est verrouillée (`FOR UPDATE`) le temps de vérifier le solde.

La même synchronisation recalcule l'expérience (seed, upload, ancienneté, messages forum) et le niveau qui en découle (`ProgressionService`).

---

## Recherche plein texte

La recherche du catalogue utilise l'index FULLTEXT InnoDB
`torrents.ft_torrents_search` (`title`, `description`), ajouté par la migration
0068 pour tenir un catalogue de 50 000 à 100 000 torrents.

L'environnement cible est MariaDB 10.11 : pas de parser `ngram` (extension
MySQL), Mroonga non installé, taille minimale de mot = 3
(`innodb_ft_min_token_size`), stopwords par défaut actifs.

Le repository interroge en BOOLEAN MODE — OU implicite sur les mots, sans
seuil des 50 % — et retombe sur le LIKE pour les recherches dont aucun mot
n'atteint la taille minimale d'indexation. Voir
`TorrentRepository::searchClause()`.
