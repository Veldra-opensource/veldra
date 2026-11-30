<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Wiki;

/**
 * Définition Cardigann pour Jackett.
 *
 * Jackett ne sait pas consommer une URL Torznab : il en produit une. Pour
 * qu'il puisse tout de même interroger Veldra, on lui fournit une définition
 * Cardigann — un fichier YAML qui décrit comment appeler l'API Torznab du
 * site. Le YAML est généré avec l'adresse réelle du site : un fichier figé
 * pointerait vers l'environnement de celui qui l'a écrit.
 *
 * Le format suit les définitions officielles de Jackett qui consomment une
 * API Torznab (ex. bitmagnet.yml) : sélecteurs CSS sur le RSS 2.0, attributs
 * lus via `[name=…]` + `attribute: value`.
 */
final class JackettDefinition
{
    /**
     * La définition complète, prête à être enregistrée dans le dossier
     * `Definitions` de Jackett.
     */
    public static function render(string $baseUrl): string
    {
        $base = rtrim($baseUrl, '/');

        return <<<YAML
        ---
        id: veldra
        name: Veldra
        description: "Veldra — tracker privé francophone. Cette définition consomme l'API Torznab native du site."
        language: fr-FR
        type: private
        encoding: UTF-8
        links:
          - {$base}/

        caps:
          categorymappings:
            - {id: 1000, cat: Console, desc: "Console"}
            - {id: 1010, cat: Console/NDS, desc: "Console/NDS"}
            - {id: 1020, cat: Console/PSP, desc: "Console/PSP"}
            - {id: 1030, cat: Console/Wii, desc: "Console/Wii"}
            - {id: 1040, cat: Console/XBox, desc: "Console/XBox"}
            - {id: 2000, cat: Movies, desc: "Movies"}
            - {id: 2010, cat: Movies/Foreign, desc: "Movies/Foreign"}
            - {id: 2020, cat: Movies/Other, desc: "Movies/Other"}
            - {id: 2030, cat: Movies/SD, desc: "Movies/SD"}
            - {id: 2040, cat: Movies/HD, desc: "Movies/HD"}
            - {id: 2045, cat: Movies/UHD, desc: "Movies/UHD"}
            - {id: 2050, cat: Movies/BluRay, desc: "Movies/BluRay"}
            - {id: 2060, cat: Movies/3D, desc: "Movies/3D"}
            - {id: 2070, cat: Movies/DVD, desc: "Movies/DVD"}
            - {id: 3000, cat: Audio, desc: "Audio"}
            - {id: 3010, cat: Audio/MP3, desc: "Audio/MP3"}
            - {id: 3020, cat: Audio/Video, desc: "Audio/Video"}
            - {id: 3030, cat: Audio/Audiobook, desc: "Audio/Audiobook"}
            - {id: 3040, cat: Audio/Lossless, desc: "Audio/Lossless"}
            - {id: 4000, cat: PC, desc: "PC"}
            - {id: 4010, cat: PC/0day, desc: "PC/0day"}
            - {id: 4020, cat: PC/ISO, desc: "PC/ISO"}
            - {id: 4030, cat: PC/Mac, desc: "PC/Mac"}
            - {id: 4040, cat: PC/Mobile-Other, desc: "PC/Mobile-Other"}
            - {id: 4050, cat: PC/Games, desc: "PC/Games"}
            - {id: 5000, cat: TV, desc: "TV"}
            - {id: 5020, cat: TV/Foreign, desc: "TV/Foreign"}
            - {id: 5030, cat: TV/SD, desc: "TV/SD"}
            - {id: 5040, cat: TV/HD, desc: "TV/HD"}
            - {id: 5045, cat: TV/UHD, desc: "TV/UHD"}
            - {id: 5050, cat: TV/Other, desc: "TV/Other"}
            - {id: 5060, cat: TV/Sport, desc: "TV/Sport"}
            - {id: 5070, cat: TV/Anime, desc: "TV/Anime"}
            - {id: 5080, cat: TV/Documentary, desc: "TV/Documentary"}
            - {id: 6000, cat: XXX, desc: "XXX"}
            - {id: 6010, cat: XXX/DVD, desc: "XXX/DVD"}
            - {id: 6020, cat: XXX/WMV, desc: "XXX/WMV"}
            - {id: 6030, cat: XXX/XviD, desc: "XXX/XviD"}
            - {id: 6040, cat: XXX/x264, desc: "XXX/x264"}
            - {id: 7000, cat: Books, desc: "Books"}
            - {id: 7010, cat: Books/Mags, desc: "Books/Mags"}
            - {id: 7020, cat: Books/EBook, desc: "Books/EBook"}
            - {id: 7030, cat: Books/Comics, desc: "Books/Comics"}

          modes:
            search: [q]
            tv-search: [q, season, ep, imdbid, tmdbid, tvdbid]
            movie-search: [q, imdbid, tmdbid]
            music-search: [q]
            book-search: [q]

        settings:
          - name: apikey
            type: text
            label: API Key
          - name: info_key
            type: info
            label: Où trouver votre clé
            default: "Créez un jeton dans les réglages du site, section Accès et API."

        search:
          paths:
            - path: /api/v1/torznab
              response:
                type: xml
          inputs:
            t: "{{ .Query.Type }}"
            q: "{{ .Keywords }}"
            cat: "{{ join .Categories \",\" }}"
            imdbid: "{{ .Query.IMDBIDShort }}"
            tmdbid: "{{ .Query.TMDBID }}"
            tvdbid: "{{ .Query.TVDBID }}"
            season: "{{ .Query.Season }}"
            ep: "{{ .Query.Ep }}"
            limit: 100
            apikey: "{{ .Config.apikey }}"

          rows:
            selector: rss > channel > item

          fields:
            category:
              selector: "[name=category]"
              attribute: value
            title:
              selector: title
            details:
              selector: guid
            download:
              selector: link
            date:
              selector: pubDate
              filters:
                - name: dateparse
                  args: "ddd, dd MMM yyyy HH:mm:ss zzz"
            size:
              selector: size
            seeders:
              selector: "[name=seeders]"
              attribute: value
            leechers:
              selector: "[name=leechers]"
              attribute: value
            grabs:
              selector: "[name=grabs]"
              attribute: value
            infohash:
              selector: "[name=infohash]"
              attribute: value
            downloadvolumefactor:
              selector: "[name=downloadvolumefactor]"
              attribute: value
            uploadvolumefactor:
              selector: "[name=uploadvolumefactor]"
              attribute: value
            minimumratio:
              selector: "[name=minimumratio]"
              attribute: value
            minimumseedtime:
              selector: "[name=minimumseedtime]"
              attribute: value
        # torznab xml
        YAML;
    }
}