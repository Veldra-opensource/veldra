<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Media;

use AtlasTorrent\Core\Exceptions\UploadException;

/**
 * Compression des images du forum en WebP.
 *
 * Le fichier déposé est décodé, redimensionné (dimension maximale, proportions
 * conservées) puis ré-encodé en WebP. La ré-encodage garantit que le contenu
 * servi ne peut jamais être un exécutable, un SVG ou un polyglotte : seule une
 * image WebP produite ici est écrite sur disque (SECURITY.md).
 *
 * Le nom disque est aléatoire : il ne reflète ni le nom d'origine ni le
 * contenu, et n'autorise aucune traversée de chemin.
 */
final class ImageOptimizer
{
    /** @param array{max_bytes: int, mimes: array<int, string>, max_dimension: int, quality: int} $limits */
    public function __construct(
        private readonly string $outputDir,
        private readonly array $limits,
    ) {
    }

    /**
     * Valide, redimensionne et encode l'image en WebP.
     *
     * @return array{filename: string, mime: string, size_bytes: int, width: int, height: int}
     * @throws UploadException Si le fichier n'est pas une image acceptée.
     */
    public function optimize(string $sourcePath): array
    {
        $this->assertAvailable();

        $data = @file_get_contents($sourcePath);

        if ($data === false || $data === '') {
            throw new UploadException('Impossible de lire le fichier envoyé.');
        }

        $info = @getimagesize($sourcePath);

        if ($info === false) {
            throw new UploadException('Ce fichier n’est pas une image.');
        }

        $mime = (string) $info['mime'];

        if (!in_array($mime, $this->limits['mimes'], true)) {
            throw new UploadException('Format d’image non accepté.');
        }

        $image = @imagecreatefromstring($data);
        unset($data);

        if ($image === false) {
            throw new UploadException('Cette image est illisible ou corrompue.');
        }

        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);

        $image = $this->resize($image, $sourceWidth, $sourceHeight);
        $width = imagesx($image);
        $height = imagesy($image);

        $webp = $this->encode($image);
        imagedestroy($image);

        if ($webp === '' || $webp === false) {
            throw new UploadException('La compression de l’image a échoué.');
        }

        $this->ensureOutputDir();

        // 16 octets aléatoires : 32 caractères hexadécimaux + .webp.
        $filename = bin2hex(random_bytes(16)) . '.webp';

        if (@file_put_contents($this->outputDir . '/' . $filename, $webp) === false) {
            throw new UploadException('Le stockage de l’image a échoué.');
        }

        return [
            'filename' => $filename,
            'mime' => 'image/webp',
            'size_bytes' => (int) strlen($webp),
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Vérifie que le serveur sait produire du WebP.
     *
     * @throws UploadException
     */
    public function assertAvailable(): void
    {
        if (!function_exists('imagewebp')) {
            throw new UploadException(
                'La compression WebP est indisponible sur ce serveur (extension GD manquante).'
            );
        }
    }

    /**
     * Réduit une image dépassant la dimension maximale, sans jamais l'agrandir.
     *
     * @param \GdImage $image
     */
    private function resize(\GdImage $image, int $width, int $height): \GdImage
    {
        $max = max(1, (int) $this->limits['max_dimension']);

        if ($width <= $max && $height <= $max) {
            return $image;
        }

        $ratio = min($max / $width, $max / $height);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);

        // Préserve la transparence (PNG/GIF) pendant le redimensionnement.
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
        imagefill($resized, 0, 0, $transparent);

        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($image);

        return $resized;
    }

    /**
     * @return string|false
     */
    private function encode(\GdImage $image): string|false
    {
        ob_start();
        $ok = imagewebp($image, null, max(1, min(100, (int) $this->limits['quality'])));

        return $ok ? (string) ob_get_clean() : (ob_get_clean() ?: false);
    }

    private function ensureOutputDir(): void
    {
        if (is_dir($this->outputDir)) {
            return;
        }

        if (!@mkdir($this->outputDir, 0o700, true) && !is_dir($this->outputDir)) {
            throw new UploadException('Le stockage des images est indisponible.');
        }
    }
}
