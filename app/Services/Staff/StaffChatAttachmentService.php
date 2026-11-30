<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Staff;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Exceptions\UploadException;
use AtlasTorrent\Core\Media\ImageOptimizer;
use AtlasTorrent\Repositories\StaffMessageRepository;

/**
 * Pièces jointes du chat staff.
 *
 * Même chaîne que le forum et les messages privés : dépôt qui recompile
 * en WebP (ImageOptimizer), rattachement au message, diffusion de fichiers
 * enregistrés en base. Le dossier est dédié à l'administration — jamais
 * mélangé avec les autres uploads.
 *
 * La rétention est de 14 jours : au-delà, messages et images sont
 * automatiquement supprimés par StaffChatPurgeTask.
 */
final class StaffChatAttachmentService
{
    private const FILENAME_PATTERN = '/^[a-f0-9]{32}\.webp$/';

    public function __construct(
        private readonly StaffMessageRepository $messages,
        private readonly ImageOptimizer $optimizer,
        private readonly Config $config,
        private readonly string $directory,
    ) {
    }

    /**
     * Dépose une image : validation, compression WebP, enregistrement disque.
     *
     * @param array<string, mixed> $file Entrée $_FILES, non fiable.
     * @return array{filename: string, width: int, height: int, size_bytes: int}
     * @throws UploadException
     */
    public function store(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new UploadException('Aucun fichier reçu ou transfert interrompu.');
        }

        /** @var array{max_bytes: int} $limits */
        $limits = (array) $this->config->get('site.uploads.staff-chat', []);
        $size = (int) ($file['size'] ?? 0);

        if ($size > ($limits['max_bytes'] ?? 8 * 1024 * 1024)) {
            throw new UploadException('L\'image dépasse la taille maximale autorisée.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new UploadException('Le fichier envoyé n\'est pas valide.');
        }

        // optimize() valide le type MIME, redimensionne et encode en WebP.
        $image = $this->optimizer->optimize($tmpPath);

        return $image;
    }

    /**
     * Rattache une image à un message en base.
     */
    public function attach(int $messageId, array $image): void
    {
        $this->messages->addAttachment($messageId, $image);
    }

    /**
     * Chemin disque d'un fichier, vérifié contre la base.
     *
     * @throws NotFoundException Si le fichier n'existe pas en base ou sur disque.
     */
    public function pathFor(string $filename): string
    {
        if (!preg_match(self::FILENAME_PATTERN, $filename)) {
            throw new NotFoundException('Nom de fichier invalide.');
        }

        $row = $this->messages->findAttachmentByFilename($filename);

        if ($row === null) {
            throw new NotFoundException('Image introuvable.');
        }

        $path = $this->directory . '/' . $filename;

        if (!is_file($path) || !is_readable($path)) {
            throw new NotFoundException('Image introuvable sur le disque.');
        }

        return $path;
    }

    /**
     * Purge les messages et images de plus de N jours.
     *
     * Supprime d'abord les fichiers disque, puis les enregistrements base
     * (le cascade supprime les attachments liés aux messages supprimés).
     */
    public function purgeOlderThan(int $days): int
    {
        $messages = $this->messages->olderThan($days);

        if ($messages === []) {
            return 0;
        }

        // Supprimer les fichiers disque d'abord.
        foreach ($messages as $message) {
            $attachments = $this->messages->attachmentsForMessage((int) $message['id']);
            foreach ($attachments as $attachment) {
                $filename = (string) ($attachment['filename'] ?? '');
                if (preg_match(self::FILENAME_PATTERN, $filename)) {
                    $path = $this->directory . '/' . $filename;
                    if (is_file($path)) {
                        @unlink($path);
                    }
                }
            }
        }

        // Supprimer les messages (cascade → attachments).
        $count = 0;
        foreach ($messages as $message) {
            $count += $this->messages->deleteById((int) $message['id']);
        }

        return $count;
    }
}
