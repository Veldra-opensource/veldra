# Essai de publication par API

Sur une instance de test, activez `API_TORRENT_SUBMISSION=true` dans le fichier `.env`. Sans cette configuration, la route répond 404 après authentification.

`POST /api/v1/torrents` reçoit une seule publication en multipart. Présentez un jeton personnel dans l’en-tête `Authorization: Bearer …`. Le compte doit détenir la permission `torrent.upload`. Utilisez un compte et un jeton de test. L’activation fait bénéficier les jetons existants des droits de publication de leurs titulaires. Étudiez une autorisation de jeton distincte avant un déploiement public.

Les champs requis sont `torrent`, `category_id`, `description` et les `attributes[groupe][]` requis par la catégorie. Les champs facultatifs suivent le formulaire web, dont `title`, `imdb_id`, `tmdb_id`, `nfo` et `screenshots[]`. Le premier essai utilise des fichiers fictifs et une catégorie autorisée sur l’instance de test.

Une réponse 201 indique l’identifiant créé, le statut `pending` ou `active` et les avertissements éventuels. En présence d’un avertissement de capture ou de synchronisation, contrôlez la fiche existante avant toute nouvelle tentative. Un doublon renvoie 409. Une validation refusée renvoie 422 et une permission manquante renvoie 403.

Avant déploiement, vérifier sur l’instance de test la permission de publication, les détails obligatoires, un envoi complet avec NFO et capture, le doublon, la file de modération et l’enregistrement auprès du tracker. Aucune modification du logiciel tracker n’est requise.
