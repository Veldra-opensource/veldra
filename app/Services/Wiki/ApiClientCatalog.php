<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Wiki;

/**
 * Logiciels capables de consommer l'indexeur Torznab du site.
 *
 * Le contenu vit ici et non dans la vue : un tutoriel est une donnée, et une
 * vue qui porterait six marches à suivre en dur mélangerait l'affichage et ce
 * qu'il affiche.
 *
 * Deux entrées ne décrivent pas une marche à suivre mais une mise en garde :
 * Jackett ne sait pas consommer une URL Torznab — il en produit une — et
 * Readarr est retiré depuis juin 2025. Les passer sous silence laisserait un
 * membre s'acharner sur un chemin qui n'existe pas.
 */
final class ApiClientCatalog
{
    /** Le logiciel est utilisable et c'est la voie conseillée. */
    public const CONSEILLE = 'conseille';

    /** Utilisable, branchement direct sur le site. */
    public const DIRECT = 'direct';

    /** Ne convient pas : la mise en garde remplace la marche à suivre. */
    public const INADAPTE = 'inadapte';

    /** Un fichier prêt à l'emploi est fourni (définition Cardigann, script…). */
    public const FICHIER = 'fichier';

    /**
     * Le catalogue, dans l'ordre d'affichage.
     *
     * `steps` : chaque entrée porte un titre et une liste de gestes précis.
     * `fields` : les valeurs à recopier, rendues en tableau.
     * `notes`  : ce qu'il faut savoir une fois que ça marche.
     *
     * @param string $baseUrl Adresse du site, injectée dans les exemples.
     *
     * @return list<array{
     *     id: string, name: string, tagline: string, statut: string,
     *     resume: string,
     *     steps: list<array{titre: string, gestes: list<string>}>,
     *     fields: list<array{champ: string, valeur: string, note: string}>,
     *     notes: list<string>,
     *     file: array{url: string, nom: string}|null
     * }>
     */
    public static function all(string $baseUrl): array
    {
        return [
            self::prowlarr($baseUrl),
            self::sonarr($baseUrl),
            self::radarr($baseUrl),
            self::lidarr($baseUrl),
            self::client($baseUrl),
            self::script($baseUrl),
            self::jackett(),
            self::readarr(),
        ];
    }

    /**
     * Identifiant du logiciel affiché par défaut : le premier conseillé.
     */
    public static function defaultId(): string
    {
        return 'prowlarr';
    }

    /** @return array<string, mixed> */
    private static function prowlarr(string $base): array
    {
        return [
            'id' => 'prowlarr',
            'name' => 'Prowlarr',
            'tagline' => 'Le point d’entrée conseillé : un seul réglage, distribué à tous vos *arr.',
            'statut' => self::CONSEILLE,
            'resume' => 'Prowlarr tient vos indexeurs à un seul endroit et les recopie dans '
                . 'Sonarr, Radarr et Lidarr. Déclarer Veldra une fois suffit : les autres '
                . 'logiciels le reçoivent sans que vous y touchiez. C’est aussi le seul '
                . 'endroit où corriger une clé le jour où vous la changez.',
            'steps' => [
                [
                    'titre' => '1. Déclarer Veldra comme indexeur',
                    'gestes' => [
                        'Ouvrir <strong>Indexers</strong> dans le menu de gauche, puis <strong>Add Indexer</strong> en haut.',
                        'Chercher <strong>Generic Torznab</strong> dans la liste et le sélectionner.',
                        'Remplir les champs du tableau ci-dessous.',
                        'Cliquer <strong>Test</strong> : Prowlarr appelle <code>t=caps</code> et doit afficher une pastille verte.',
                        'Enregistrer avec <strong>Save</strong>.',
                    ],
                ],
                [
                    'titre' => '2. Relier Prowlarr à vos *arr',
                    'gestes' => [
                        'Ouvrir <strong>Settings → Apps</strong>, puis <strong>+</strong>.',
                        'Choisir <strong>Sonarr</strong> (ou Radarr, Lidarr).',
                        '<strong>Prowlarr Server</strong> : l’adresse de Prowlarr telle que l’autre logiciel la joint, par exemple <code>http://prowlarr:9696</code>.',
                        '<strong>Sonarr Server</strong> : l’adresse de Sonarr, par exemple <code>http://sonarr:8989</code>.',
                        '<strong>API Key</strong> : la clé de Sonarr, dans <em>ses</em> réglages, <strong>Settings → General</strong>.',
                        '<strong>Sync Level</strong> : <strong>Full Sync</strong> — Prowlarr tient alors les indexeurs à jour tout seul.',
                        'Tester, puis enregistrer.',
                    ],
                ],
                [
                    'titre' => '3. Vérifier que la greffe a pris',
                    'gestes' => [
                        'Dans Sonarr, ouvrir <strong>Settings → Indexers</strong> : Veldra doit y être apparu seul.',
                        'Ne pas le modifier depuis Sonarr : en <em>Full Sync</em>, Prowlarr écrase les changements au prochain passage.',
                    ],
                ],
            ],
            'fields' => [
                ['champ' => 'Name', 'valeur' => 'Veldra', 'note' => 'Libre : c’est le nom que vous verrez dans vos *arr.'],
                ['champ' => 'URL', 'valeur' => $base, 'note' => 'L’adresse du site, sans rien après.'],
                ['champ' => 'API Path', 'valeur' => '/api/v1/torznab', 'note' => 'À corriger : Prowlarr propose <code>/api</code> par défaut.'],
                ['champ' => 'API Key', 'valeur' => 'votre jeton personnel', 'note' => 'Créé dans Réglages → Accès et API.'],
                ['champ' => 'Categories', 'valeur' => '2000, 5000', 'note' => 'Films et séries. Voir la table complète plus bas.'],
            ],
            'notes' => [
                'Une seule clé à tenir à jour, quel que soit le nombre de *arr branchés.',
                'Prowlarr sait aussi lancer une recherche manuelle sur Veldra depuis son propre écran <strong>Search</strong>.',
                'Si le test échoue, l’erreur affichée vient de Veldra et dit précisément quoi : jeton inconnu, révoqué, ou trop de requêtes.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function sonarr(string $base): array
    {
        return self::arr(
            'sonarr',
            'Sonarr',
            'Séries',
            'Sonarr gère les séries. Branché directement sur Veldra, il interroge '
                . 'l’indexeur à chaque recherche d’épisode et toutes les quinze minutes '
                . 'pour les nouveautés.',
            $base,
            '5000',
            'Séries',
            [
                'Veldra sait filtrer par <strong>saison et épisode</strong> : Sonarr demande <code>S02E05</code>, il ne reçoit que cet épisode.',
                'Le nommage de la release doit contenir <code>S02E05</code> pour être reconnu — un titre exotique passera à côté.',
                'Le <strong>temps de seed exigé</strong> est transmis : Sonarr ne retirera pas un torrent avant l’échéance, ce qui évite les hit &amp; run.',
            ],
        );
    }

    /** @return array<string, mixed> */
    private static function radarr(string $base): array
    {
        return self::arr(
            'radarr',
            'Radarr',
            'Films',
            'Radarr gère les films. Le branchement est identique à celui de Sonarr, '
                . 'seule la catégorie change.',
            $base,
            '2000',
            'Films',
            [
                'Veldra transmet <code>imdbid</code> et <code>tmdbid</code> : Radarr retrouve le bon film même si le titre diffère.',
                'Le <strong>freeleech est signalé</strong> release par release. Dans un profil de qualité, vous pouvez donc n’accepter que du gratuit.',
                'Le ratio minimum du site est transmis : Radarr en tient compte dans ses règles de conservation.',
            ],
        );
    }

    /** @return array<string, mixed> */
    private static function lidarr(string $base): array
    {
        return self::arr(
            'lidarr',
            'Lidarr',
            'Musique',
            'Lidarr gère la musique. Veldra déclare la recherche audio dans ses '
                . 'capacités, donc Lidarr l’accepte comme n’importe quel indexeur.',
            $base,
            '3000',
            'Musique',
            [
                'La catégorie <code>3000</code> couvre toute la musique ; <code>3040</code> vise le sans-perte.',
                'Lidarr teste l’indexeur en cherchant une catégorie audio : si le catalogue n’en contient encore aucune, le test peut rester vide sans que rien soit cassé.',
            ],
        );
    }

    /**
     * Marche à suivre commune à Sonarr, Radarr et Lidarr : même écran, mêmes
     * champs, seule la catégorie change.
     *
     * @param list<string> $notes
     * @return array<string, mixed>
     */
    private static function arr(
        string $id,
        string $nom,
        string $domaine,
        string $resume,
        string $base,
        string $categorie,
        string $libelleCategorie,
        array $notes,
    ): array {
        return [
            'id' => $id,
            'name' => $nom,
            'tagline' => $domaine . ' — branchement direct, sans intermédiaire.',
            'statut' => self::DIRECT,
            'resume' => $resume,
            'steps' => [
                [
                    'titre' => '1. Ouvrir l’écran des indexeurs',
                    'gestes' => [
                        'Menu <strong>Settings → Indexers</strong>.',
                        'Cliquer le gros <strong>+</strong> en bas de la liste.',
                    ],
                ],
                [
                    'titre' => '2. Choisir Torznab',
                    'gestes' => [
                        'Faire défiler jusqu’à <strong>Torznab</strong>, tout en bas de la fenêtre.',
                        'Sélectionner <strong>Custom</strong>.',
                    ],
                ],
                [
                    'titre' => '3. Renseigner Veldra',
                    'gestes' => [
                        'Remplir les champs du tableau ci-dessous et laisser le reste tel quel.',
                        'Cocher la catégorie <strong>' . $categorie . ' (' . $libelleCategorie . ')</strong>.',
                        'Cliquer <strong>Test</strong> : la pastille doit passer au vert.',
                        'Enregistrer avec <strong>Save</strong>.',
                    ],
                ],
            ],
            'fields' => [
                ['champ' => 'Name', 'valeur' => 'Veldra', 'note' => 'Libre.'],
                ['champ' => 'URL', 'valeur' => $base, 'note' => 'L’adresse du site, sans rien après.'],
                ['champ' => 'API Path', 'valeur' => '/api/v1/torznab', 'note' => 'À corriger : <code>/api</code> est proposé par défaut.'],
                ['champ' => 'API Key', 'valeur' => 'votre jeton personnel', 'note' => 'Réglages → Accès et API.'],
                ['champ' => 'Categories', 'valeur' => $categorie, 'note' => $libelleCategorie . '.'],
            ],
            'notes' => $notes,
        ];
    }

    /** @return array<string, mixed> */
    private static function client(string $base): array
    {
        return [
            'id' => 'client',
            'name' => 'Client torrent (RSS)',
            'tagline' => 'qBittorrent, Transmission, Deluge : sans aucun *arr.',
            'statut' => self::DIRECT,
            'resume' => 'Pour récupérer les nouveautés sans installer de *arr, le site publie '
                . 'un flux RSS. Le client torrent le lit et télécharge ce qui correspond à vos '
                . 'règles. C’est le plus simple, mais il n’y a ni recherche ni suivi de série.',
            'steps' => [
                [
                    'titre' => '1. Obtenir la clé RSS',
                    'gestes' => [
                        'Ouvrir <a href="/parametres/acces">Réglages → Accès et API</a>.',
                        'Copier la <strong>clé RSS</strong>. Elle est distincte du jeton d’API.',
                    ],
                ],
                [
                    'titre' => '2. Ajouter le flux dans qBittorrent',
                    'gestes' => [
                        'Menu <strong>Vue → Lecteur de flux RSS</strong> pour l’afficher.',
                        'Clic droit dans le panneau, <strong>Nouvel abonnement</strong>.',
                        'Coller l’adresse du flux, indiquée ci-dessous.',
                        'Régler l’intervalle dans <strong>Outils → Options → RSS</strong> — un quart d’heure suffit.',
                    ],
                ],
                [
                    'titre' => '3. Filtrer (facultatif)',
                    'gestes' => [
                        '<strong>Télécharger automatiquement</strong> ouvre l’éditeur de règles.',
                        'Une règle par série ou par qualité, avec le dossier de destination.',
                    ],
                ],
            ],
            'fields' => [
                ['champ' => 'Adresse du flux', 'valeur' => $base . '/rss/VOTRE_CLE_RSS', 'note' => 'Remplacer par votre clé.'],
                ['champ' => 'Intervalle', 'valeur' => '15 minutes', 'note' => 'Inutile d’aller plus vite : le flux n’est rafraîchi qu’à la minute.'],
            ],
            'notes' => [
                'Le flux respecte vos préférences, <strong>filtre adulte compris</strong>.',
                'La clé RSS donne accès au catalogue et porte votre passkey : elle ne se partage pas.',
                'Pas de recherche possible par ce chemin : le flux ne montre que les publications récentes.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function script(string $base): array
    {
        return [
            'id' => 'script',
            'name' => 'Votre propre outil',
            'tagline' => 'API REST et Torznab, en ligne de commande ou dans un script.',
            'statut' => self::DIRECT,
            'resume' => 'Le site expose une API REST en plus de l’indexeur Torznab. Le jeton '
                . 'se passe dans l’en-tête <code>Authorization</code>, ou dans <code>?apikey=</code> '
                . 'pour Torznab — les *arr ne savent pas envoyer d’en-tête.',
            'steps' => [
                [
                    'titre' => '1. Créer un jeton dédié',
                    'gestes' => [
                        'Ouvrir <a href="/parametres/acces">Réglages → Accès et API</a>.',
                        'Le nommer d’après son usage : « script maison », « veille », etc.',
                        'Copier la valeur : elle n’est affichée qu’une fois.',
                    ],
                ],
                [
                    'titre' => '2. Appeler l’API',
                    'gestes' => [
                        'Les exemples <code>curl</code> se trouvent plus bas sur cette page.',
                        'Les points d’entrée REST et les paramètres Torznab y sont détaillés.',
                    ],
                ],
            ],
            'fields' => [
                ['champ' => 'REST', 'valeur' => $base . '/api/v1/…', 'note' => 'En-tête <code>Authorization: Bearer …</code>'],
                ['champ' => 'Torznab', 'valeur' => $base . '/api/v1/torznab', 'note' => 'Paramètre <code>?apikey=…</code>'],
                ['champ' => 'Limite', 'valeur' => '120 appels/minute', 'note' => 'Par jeton. Au-delà : réponse 429.'],
            ],
            'notes' => [
                'Un jeton par outil : on en révoque un sans casser les autres.',
                'Le filtre adulte de votre compte s’applique aussi à l’API.',
                'Les réponses Torznab sont du RSS 2.0 étendu ; les réponses REST, du JSON.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function jackett(): array
    {
        return [
            'id' => 'jackett',
            'name' => 'Jackett',
            'tagline' => 'Fichier Cardigann prêt à l’emploi : Jackett interroge Veldra via son API.',
            'statut' => self::FICHIER,
            'resume' => 'Jackett ne sait pas consommer une adresse Torznab : il en <em>produit</em> '
                . 'une. Pour l’utiliser avec Veldra, on lui fournit une définition '
                . '<strong>Cardigann</strong> — un fichier YAML qui décrit comment appeler '
                . 'l’API du site. Le fichier est prêt et généré avec l’adresse de ce site : '
                . 'il n’y a plus qu’à le poser dans le dossier <code>Definitions</code> de Jackett.',
            'steps' => [
                [
                    'titre' => '1. Télécharger la définition',
                    'gestes' => [
                        'Cliquer sur le lien de téléchargement ci-dessous : le fichier <code>veldra-jackett.yml</code> est généré avec l’adresse de ce site.',
                        'Le fichier ne contient aucun secret : votre jeton personnel est saisi dans Jackett, pas embarqué ici.',
                    ],
                ],
                [
                    'titre' => '2. L’installer dans Jackett',
                    'gestes' => [
                        'Copier le fichier dans le dossier <code>Definitions</code> de Jackett, à côté des autres <code>.yml</code>.',
                        'Redémarrer Jackett (ou recharger sa page) pour qu’il détecte la nouvelle définition.',
                        'Ouvrir <strong>Add Indexer</strong>, chercher <strong>Veldra</strong> et le sélectionner.',
                        'Renseigner votre <strong>API Key</strong> — le jeton créé dans <a href="/parametres/acces">Réglages → Accès et API</a>.',
                        'Cliquer <strong>Save</strong> : Jackett teste la définition et doit afficher une pastille verte.',
                    ],
                ],
                [
                    'titre' => '3. Brancher Jackett sur vos *arr',
                    'gestes' => [
                        'Jackett expose alors Veldra en Torznab : ajouter l’indexeur Jackett dans Sonarr, Radarr ou Lidarr comme d’habitude.',
                        'L’URL Torznab de Jackett se lit dans son interface, à côté de l’indexeur Veldra.',
                    ],
                ],
            ],
            'fields' => [
                ['champ' => 'Fichier', 'valeur' => 'veldra-jackett.yml', 'note' => 'Téléchargé depuis le lien ci-dessous.'],
                ['champ' => 'Dossier', 'valeur' => 'Definitions', 'note' => 'Dans le répertoire d’installation de Jackett.'],
                ['champ' => 'API Key', 'valeur' => 'votre jeton personnel', 'note' => 'Réglages → Accès et API.'],
            ],
            'notes' => [
                'La définition appelle l’API Torznab native de Veldra : même résultat que Prowlarr, sans passer par le HTML du site.',
                'Si votre site est servi à une autre adresse que celle du fichier, ajuster l’URL dans l’interface de Jackett (champ Base URL de l’indexeur).',
                'Prowlarr reste plus simple : un seul réglage, distribué à tous vos *arr, sans fichier à installer.',
            ],
            'file' => ['url' => '/wiki/jackett.yml', 'nom' => 'veldra-jackett.yml'],
        ];
    }

    /** @return array<string, mixed> */
    private static function readarr(): array
    {
        return [
            'id' => 'readarr',
            'name' => 'Readarr',
            'tagline' => 'Projet retiré depuis juin 2025.',
            'statut' => self::INADAPTE,
            'resume' => 'Readarr gérait les livres. Le projet a été <strong>retiré le 27 juin 2025</strong> : '
                . 'son dépôt est archivé, ses images Docker ne sont plus publiées, et ses '
                . 'recherches de métadonnées échouent de plus en plus. Une installation '
                . 'existante continue de tourner, mais plus rien ne sera corrigé.',
            'steps' => [
                [
                    'titre' => 'Si Readarr tourne déjà chez vous',
                    'gestes' => [
                        'Le branchement est celui de Sonarr : <strong>Settings → Indexers → + → Torznab → Custom</strong>.',
                        'Catégorie <code>7000</code> pour les livres.',
                        'Cela fonctionnera tant que votre installation fonctionne — sans garantie dans la durée.',
                    ],
                ],
                [
                    'titre' => 'Pour commencer aujourd’hui',
                    'gestes' => [
                        'Aucun *arr n’est maintenu pour les livres en 2026.',
                        '<strong>LazyLibrarian</strong> est ce qui s’en rapproche le plus et reste développé : il cherche sur les indexeurs et passe les résultats au client torrent.',
                        'Dans LazyLibrarian : <strong>Settings → Indexers → Add Indexer</strong>, type <strong>Torznab</strong>, puis les mêmes valeurs que Readarr (URL du site, chemin <code>/api/v1/torznab</code>, catégorie <code>7000</code>).',
                        'Sinon, le flux RSS ou la recherche du site suffisent pour un usage occasionnel.',
                    ],
                ],
            ],
            'fields' => [],
            'notes' => [
                'Veldra continue d’annoncer la recherche de livres : le jour où un successeur apparaît, il fonctionnera sans rien changer ici.',
                'LazyLibrarian accepte les indexeurs Torznab : c’est la voie à retenir pour automatiser les livres en 2026.',
            ],
        ];
    }

    /**
     * Catégories Newznab à cocher, par usage.
     *
     * @return list<array{code: string, libelle: string, usage: string}>
     */
    public static function categories(): array
    {
        return [
            ['code' => '2000', 'libelle' => 'Films', 'usage' => 'Radarr'],
            ['code' => '5000', 'libelle' => 'Séries', 'usage' => 'Sonarr'],
            ['code' => '3000', 'libelle' => 'Musique', 'usage' => 'Lidarr'],
            ['code' => '4000', 'libelle' => 'Logiciels', 'usage' => '—'],
            ['code' => '1000', 'libelle' => 'Jeux vidéo', 'usage' => '—'],
            ['code' => '7000', 'libelle' => 'Livres & BD', 'usage' => '—'],
            ['code' => '6000', 'libelle' => 'XXX', 'usage' => 'Masqué si le filtre adulte est actif'],
        ];
    }
}
