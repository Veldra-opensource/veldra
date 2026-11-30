<?php

declare(strict_types=1);

namespace AtlasTorrent\Services\Forum;

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Exceptions\NotFoundException;
use AtlasTorrent\Core\Exceptions\UploadException;
use AtlasTorrent\Core\Media\ImageOptimizer;
use AtlasTorrent\Repositories\ForumAttachmentRepository;

/**
 * Pièces jointes du forum : dépôt, rattachement, diffusion, purge.
 *
 * Le dépôt transforme l'image en WebP (ImageOptimizer) et crée la ligne en
 * base sans message lié ; le rattachement à un message a lieu à la
 * publication, quand le contenu est connu. Le service ne gère que des noms
 * disque aléatoires : aucun chemin n'est jamais construit depuis une entrée
 * utilisateur.
 */
final class ForumAttachmentService
{
    /** Motif des noms disque produits par ImageOptimizer. */
    private const FILENAME_PATTERN = '/^[a-f0-9]{32}\.webp$/';

    public function __construct(
        private readonly ForumAttachmentRepository $attachments,
        private readonly ImageOptimizer $optimizer,
        private readonly Config $config,
        private readonly string $directory,
    ) {
    }

    /**
     * Dépose une image : validation, compression WebP, enregistrement.
     *
     * @param array<string, mixed> $file Entrée $_FILES, non fiable.
     * @return array{id: int, url: string, markdown: string}
     * @throws UploadException
     */
    public function store(int $userId, array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new UploadException('Aucun fichier reçu ou transfert interrompu.');
        }

        /** @var array{max_bytes: int} $limits */
        $limits = (array) $this->config->get('site.uploads.forum', []);
        $size = (int) ($file['size'] ?? 0);

        if ($size <= 0 || $size > (int) $limits['max_bytes']) {
            throw new UploadException('Le fichier est vide ou dépasse la taille autorisée.');
        }

        $originalName = $this->sanitizeName((string) ($file['name'] ?? ''));

        $optimized = $this->optimizer->optimize((string) $file['tmp_name']);
        $id = $this->attachments->create($userId, $optimized, $originalName);

        $url = '/uploads/forum/' . $optimized['filename'];

        return [
            'id' => $id,
            'url' => $url,
            'markdown' => '![' . $originalName . '](' . $url . ')',
        ];
    }

    /**
     * Rattache à un message les images de l'auteur référencées dans son contenu.
     */
    public function linkToPost(int $postId, int $userId, string $content): void
    {
        preg_match_all('#/uploads/forum/([a-f0-9]{32}\.webp)#', $content, $matches);

        if (($matches[1] ?? []) === []) {
            return;
        }

        $this->attachments->linkToPost($postId, $userId, array_values(array_unique($matches[1])));
    }

    /**
     * Chemin disque d'une pièce à diffuser, ou null si inconnue.
     */
    public function pathFor(string $filename): ?string
    {
        if (preg_match(self::FILENAME_PATTERN, $filename) !== 1) {
            return null;
        }

        if ($this->attachments->findByFilename($filename) === null) {
            return null;
        }

        $path = $this->directory . '/' . $filename;

        return is_file($path) ? $path : null;
    }

    /**
     * Supprime les pièces d'un message (base et fichiers).
     */
    public function deletePostAttachments(int $postId): void
    {
        foreach ($this->attachments->deleteByPost($postId) as $filename) {
            $this->unlink($filename);
        }
    }

    /**
     * Purge les uploads jamais publiés et supprime leurs fichiers.
     *
     * @return int Nombre de pièces purgées.
     */
    public function purgeOrphans(): int
    {
        $days = max(0, (int) ($this->config->get('site.uploads.forum.cleanup_orphan_days', 1)));
        $olderThan = date('Y-m-d H:i:s', time() - $days * 86400);
        $filenames = $this->attachments->purgeOrphans($olderThan);

        foreach ($filenames as $filename) {
            $this->unlink($filename);
        }

        return count($filenames);
    }

    private function unlink(string $filename): void
    {
        $path = $this->directory . '/' . $filename;

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Nom d'origine réduit à un libellé d'image sûr : sans chemin, crochets
     * ni retour à la ligne (l'alt de la syntaxe Markdown ne doit pas pouvoir
     * en sortir).
     */
    private function sanitizeName(string $name): string
    {
        $name = preg_replace('/[\[\]\n\r]+/u', ' ', $name) ?? $name;
        $name = trim((string) $name);
        $name = mb_substr($name, 0, 190, 'UTF-8');

        return $name === '' ? 'image' : $name;
    }
}
