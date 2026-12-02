# API de l'application mobile

Préfixe : `/api/mobile/v1`. Toutes les réponses sont en JSON, erreurs comprises
(`{"error": "code", "message": "texte lisible"}`). Envoyer
`Accept: application/json`.

## Authentification

### `POST /connexion`

Corps (JSON ou formulaire) :

| Champ | Obligatoire | Description |
|---|---|---|
| `username` | oui | Pseudo |
| `password` | oui | Mot de passe |
| `secret_code` | oui | Code secret (chiffres, zéros initiaux compris) |
| `device` | non | Nom affiché de l'appareil (60 caractères au plus) |

Réponses :

- `200` : `{"token": "veldra_m_…", "expires_at": "AAAA-MM-JJ HH:MM:SS", "user": {…}}`
- `401 identifiants_incorrects` : un seul message, quel que soit le facteur faux
- `422` : champ manquant ou mal formé (`errors` détaille)
- `429 trop_de_tentatives` (avec `retry_after` en secondes) ou `429 trop_de_connexions`
- `503 maintenance` ou `503 mobile_desactive`

Les limites sont celles du formulaire web (`LoginThrottle`, `LoginSuccessLimit`),
partagées avec lui : les échecs sur le site et dans l’application comptent ensemble.

### Jeton de session

Toutes les autres routes exigent `Authorization: Bearer veldra_m_…`. Le jeton
n'est accepté nulle part ailleurs (ni dans l'URL, ni dans un autre en-tête).
Aucun cookie ni jeton CSRF n'est utilisé : une page tierce ne peut pas fixer
cet en-tête à la place de l'application.

- Seule l'empreinte SHA-256 du jeton est stockée (`mobile_sessions`).
- Aucune adresse IP ni date de dernière utilisation n'est enregistrée.
- Cinq appareils au plus par compte ; au-delà, le plus ancien est déconnecté.
- Limite : 240 requêtes par minute et par compte (`429 trop_de_requetes`).
- `401 session_invalide` : jeton inconnu, expiré ou révoqué — se reconnecter.

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/moi` | Profil du compte |
| POST | `/deconnexion` | Révoque le jeton présenté |
| GET | `/sessions` | Appareils connectés (`current` marque celui-ci) |
| POST | `/sessions/{id}/revoquer` | Déconnecte un appareil |

## Chat

Mêmes règles que le panneau du site (`ChatService`) : droits, silence,
anti-flood, 500 caractères, mentions.

| Méthode | Route | Paramètres |
|---|---|---|
| GET | `/chat/salons` | — |
| GET | `/chat/{salon}/messages` | `after`, `before`, `ids` (ids affichés, séparés par des virgules) |
| POST | `/chat/{salon}` | `content` |
| POST | `/chat/messages/{id}/reaction` | `emoji` |
| POST | `/chat/messages/{id}/supprimer` | — |
| POST | `/chat/messages/{id}/signaler` | `reason` |
| POST | `/chat/membres/{id}/silence` | `hours` (modérateurs) |

## Réglages (administration → paramètres, groupe « mobile »)

| Clé | Défaut | Effet |
|---|---|---|
| `mobile.enabled` | 1 | Autorise la connexion et l'usage de l'application |
| `mobile.session_days` | 30 | Durée de vie d'un jeton de session (1 à 365) |
