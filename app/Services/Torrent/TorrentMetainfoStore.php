<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

/**
 * Conserve le dictionnaire `info` des torrents déposés.
 *
 * Le site n'en gardait rien : il reconstruisait un fichier à partir de la base
 * — titre, liste des fichiers, tailles — en fabriquant des empreintes de
 * pièces dérivées de l'info_hash. Le résultat ressemblait à un torrent sans en
 * être un : son propre info_hash différait de celui enregistré, aucun tracker
 * ne le reconnaissait, et rien ne pouvait se télécharger.
 *
 * Les empreintes de pièces sont la seule chose qui relie un .torrent à un
 * contenu réel, et elles ne se déduisent d'aucune métadonnée. Il faut donc
 * garder les octets reçus, tels quels.
 *
 * Sur disque plutôt qu'en base : le dictionnaire pèse vingt octets par pièce,
 * soit plusieurs mégaoctets pour un gros torrent. Ce sont des données inertes,
 * lues une fois par téléchargement, jamais filtrées ni triées — une colonne
 * les ferait traverser chaque requête sur le catalogue.
 */
final class TorrentMetainfoStore
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * Range le dictionnaire d'un torrent.
     *
     * Le nom du fichier est l'info_hash : il identifie le contenu de façon
     * unique et se retrouve sans consulter la base.
     */
    public function put(string $infoHash, string $rawInfo): bool
    {
        if (!$this->ensureDirectory()) {
            return false;
        }

        // Écriture puis renommage : un fichier à moitié écrit, lu par un
        // téléchargement simultané, produirait un torrent corrompu.
        $cible = $this->path($infoHash);
        $temporaire = $cible . '.' . bin2hex(random_bytes(4));

        if (file_put_contents($temporaire, $rawInfo, LOCK_EX) === false) {
            return false;
        }

        if (!rename($temporaire, $cible)) {
            @unlink($temporaire);

            return false;
        }

        @chmod($cible, 0640);

        return true;
    }

    /**
     * Dictionnaire d'un torrent, ou null s'il n'a pas été conservé.
     *
     * Les publications antérieures à ce stockage n'en ont pas : l'appelant
     * doit savoir s'en passer plutôt que d'échouer.
     */
    public function get(string $infoHash): ?string
    {
        $chemin = $this->path($infoHash);

        if (!is_readable($chemin)) {
            return null;
        }

        $contenu = file_get_contents($chemin);

        return $contenu === false || $contenu === '' ? null : $contenu;
    }

    public function has(string $infoHash): bool
    {
        return is_readable($this->path($infoHash));
    }

    /**
     * Oublie le dictionnaire d'un torrent retiré du catalogue.
     */
    public function forget(string $infoHash): void
    {
        @unlink($this->path($infoHash));
    }

    private function path(string $infoHash): string
    {
        // Le nom est borné à l'alphabet d'un hash : rien de ce qui vient de
        // l'extérieur ne doit pouvoir désigner un fichier ailleurs.
        $sain = preg_replace('/[^a-f0-9]/i', '', $infoHash) ?? '';

        return $this->directory . '/' . strtolower(substr($sain, 0, 40)) . '.info';
    }

    private function ensureDirectory(): bool
    {
        if (is_dir($this->directory)) {
            return true;
        }

        return mkdir($this->directory, 0750, true) || is_dir($this->directory);
    }
}
