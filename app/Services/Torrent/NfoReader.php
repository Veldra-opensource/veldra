<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Torrent;

use AtlasTorrent\Core\Exceptions\UploadException;

/**
 * Lecture d'un fichier .nfo déposé par un membre.
 *
 * Un NFO est traditionnellement encodé en **CP437** : c'est le jeu de
 * caractères de la console DOS, celui qui donne aux encadrés leurs traits
 * doubles et leurs blocs pleins. Lu comme de l'UTF-8, un NFO devient un champ
 * de losanges — d'où la conversion, sans laquelle l'ASCII art dont ces fiches
 * tirent leur identité serait détruit.
 *
 * Le contenu reste du texte brut : il est échappé à l'affichage et jamais
 * interprété.
 */
final class NfoReader
{
    /** Un NFO plus gros que cela n'est plus une fiche, c'est une archive. */
    private const MAX_BYTES = 262_144;

    /** Au-delà, l'affichage devient illisible et le stockage inutile. */
    private const MAX_LINES = 2_000;

    /**
     * @throws UploadException
     */
    public function read(string $contents): string
    {
        if (trim($contents) === '') {
            throw new UploadException('Le fichier .nfo est vide.');
        }

        if (strlen($contents) > self::MAX_BYTES) {
            throw new UploadException('Le fichier .nfo est trop volumineux (256 Ko maximum).');
        }

        $texte = $this->toUtf8($contents);
        $texte = str_replace(["\r\n", "\r"], "\n", $texte);

        // Les caractères de contrôle n'apportent rien et cassent l'alignement.
        // La tabulation est convertie plutôt que retirée : la supprimer
        // décalerait les colonnes qu'elle sert à aligner.
        $texte = str_replace("\t", '    ', $texte);
        $texte = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texte) ?? $texte;

        $lignes = explode("\n", rtrim($texte));

        if (count($lignes) > self::MAX_LINES) {
            $lignes = array_slice($lignes, 0, self::MAX_LINES);
            $lignes[] = '';
            $lignes[] = '[… fiche tronquée à ' . self::MAX_LINES . ' lignes]';
        }

        return implode("\n", $lignes);
    }

    /**
     * Convertit depuis CP437, sauf si le fichier est déjà de l'UTF-8 valide.
     *
     * L'ordre compte : un NFO moderne écrit en UTF-8 passerait pour du CP437 et
     * ressortirait mojibaké, alors qu'un vrai CP437 n'est presque jamais de
     * l'UTF-8 valide dès qu'il contient un encadré.
     */
    private function toUtf8(string $contents): string
    {
        if (mb_check_encoding($contents, 'UTF-8') && $this->looksLikeText($contents)) {
            return $contents;
        }

        $converti = @iconv('CP437', 'UTF-8//TRANSLIT', $contents);

        return $converti === false ? mb_convert_encoding($contents, 'UTF-8', 'ISO-8859-1') : $converti;
    }

    /**
     * Un fichier purement ASCII est ambigu : les deux lectures donnent le même
     * résultat, autant éviter une conversion inutile.
     */
    private function looksLikeText(string $contents): bool
    {
        return preg_match('/[\x80-\xFF]/', $contents) !== 1
            || preg_match('//u', $contents) === 1;
    }
}
