# Publication par API

`POST /api/v1/torrents` publie un torrent au nom du porteur d’un jeton personnel, avec les mêmes règles que le formulaire web : catégorie autorisée, attributs obligatoires, file de modération, doublons.

## Activer la fonction

La route est désactivée par défaut et répond `404` après authentification. Pour l’ouvrir, renseignez dans le fichier `.env` :

```
API_TORRENT_SUBMISSION=true
API_UPLOAD_PER_MINUTE=10
```

`API_UPLOAD_PER_MINUTE` plafonne les envois par minute et par compte (10 par défaut). Chaque tentative compte, refus et doublons compris.

## Jeton avec la portée « upload »

Un jeton ne publie que s’il a été créé avec la case **Publier des torrents** cochée, dans Paramètres › Accès. Cette portée s’appelle `upload` dans l’API. Les jetons créés avant son introduction ne l’ont pas : il faut en créer un nouveau.

Le jeton se présente uniquement dans l’en-tête `Authorization: Bearer …`. Pour cette route, l’en-tête `X-Api-Token` et le paramètre `apikey` sont refusés. Le compte doit aussi détenir la permission `torrent.upload`.

## Préparer l’envoi : `GET /api/v1/categories`

Chaque catégorie donne ce qu’il faut pour remplir le formulaire :

```json
{
  "items": [
    {
      "id": 3,
      "slug": "films",
      "name": "Films",
      "parent": null,
      "is_adult": false,
      "can_upload": true,
      "attributes": [
        {
          "id": 12,
          "slug": "qualite",
          "name": "Qualité",
          "required": true,
          "multiple": false,
          "field": "attributes[qualite][]",
          "options": [
            { "id": 41, "slug": "1080p", "name": "1080p" },
            { "id": 42, "slug": "2160p", "name": "2160p" }
          ]
        }
      ]
    }
  ]
}
```

- `id` est la valeur à envoyer dans `category_id`.
- `can_upload` indique si le porteur du jeton peut publier dans cette catégorie (permission `torrent.upload`, et catégorie non réservée).
- Chaque groupe marqué `required: true` doit recevoir une option. Un groupe `multiple: false` n’en accepte qu’une.
- On envoie l’`id` de l’option. Le champ indiqué par `field` (`attributes[slug][]`) convient, tout comme `attributes[]` : le serveur retrouve le groupe à partir de l’option.

Les identifiants ci-dessus sont des exemples : lisez-les sur l’instance visée.

## Envoyer : `POST /api/v1/torrents`

Requête `multipart/form-data`, une publication par appel.

| Champ | Obligatoire | Contenu |
|---|---|---|
| `torrent` | oui | le fichier `.torrent` |
| `category_id` | oui | `id` d’une catégorie où `can_upload` vaut `true` |
| `description` | oui | 20 à 20 000 caractères |
| `attributes[groupe][]` | selon la catégorie | `id` des options choisies |
| `title` | non | sinon, le nom porté par le `.torrent` |
| `tmdb_id`, `imdb_id`, `tvdb_id` | non | identifiants de fiche |
| `nfo` | non | fichier `.nfo` ; à défaut, une fiche est générée |
| `screenshots[]` | non | captures d’écran |

## Réponses

| Statut | `error` | Signification |
|---|---|---|
| `201` | – | `{"id": 123, "status": "pending" ou "active", "warnings": []}` |
| `401` | `jeton_manquant`, `jeton_invalide` | jeton absent, inconnu ou révoqué |
| `403` | `portee_insuffisante` | le jeton n’a pas la portée `upload` |
| `403` | `publication_interdite` | le compte ne peut pas publier, ou pas dans cette catégorie |
| `404` | `envoi_api_desactive` | fonction désactivée sur l’instance |
| `409` | `torrent_en_double` | même `info_hash` déjà présent (voir plus bas) |
| `422` | `champs_invalides` | détail par champ dans `fields` |
| `422` | `envoi_invalide` | fichier illisible, attribut manquant, etc. (`message`) |
| `429` | `trop_de_publications` | limite par minute atteinte ; en-tête `Retry-After` |
| `429` | `trop_de_requetes` | limite générale de 120 requêtes par minute et par jeton |

Un avertissement `captures_a_verifier` ou `synchronisation_tracker_a_verifier` signale que la publication existe mais qu’une étape annexe a échoué : contrôlez la fiche plutôt que de renvoyer le fichier.

### Doublons

Un `409` décrit la publication existante :

```json
{
  "error": "torrent_en_double",
  "message": "Ce torrent existe déjà sur le site (même info_hash).",
  "info_hash": "0123456789abcdef0123456789abcdef01234567",
  "existing": { "id": 123, "title": "…", "status": "pending", "is_own": true }
}
```

`is_own: true` signifie que la publication existante vient du même compte. C’est le cas typique d’un envoi réussi dont la réponse s’est perdue (délai dépassé, `502` du proxy) : un outil d’envoi peut le compter comme publié, avec l’`id` fourni, plutôt que comme un échec.

## Vérifications avant ouverture

Sur une instance de test : jeton sans portée refusé, détails obligatoires, envoi complet avec NFO et capture, doublon, limite par minute, file de modération et enregistrement auprès du tracker. Aucune modification du logiciel tracker n’est requise.
