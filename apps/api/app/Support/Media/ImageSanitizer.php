<?php

declare(strict_types=1);

namespace App\Support\Media;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Contrôle et réencodage des photos téléversées (ticket #63).
 *
 * Le type réel est lu par `finfo`, jamais le type déclaré par le client. Le
 * SVG, le GIF et tout format hors JPEG, PNG, WebP et AVIF sont refusés. Toute
 * image acceptée est décodée puis réencodée en WebP : les métadonnées EXIF,
 * les commentaires et les charges embarquées disparaissent, et l'orientation
 * EXIF d'un JPEG de téléphone est appliquée avant la suppression.
 *
 * Le nom d'origine n'est jamais utilisé pour écrire : un nom de fichier est
 * fabriqué à partir d'un slug borné et d'un UUID, sous un disque privé.
 */
final class ImageSanitizer
{
    /**
     * Garde-fou anti-bombe de décompression (20 mégapixels).
     *
     * Un JPEG de 20 Mpx occupe environ 80 Mo décodé ; la rotation EXIF peut
     * doubler ce pic. Le plafond garde le réencodage sous `memory_limit=256M`
     * même pour une photo portrait de téléphone.
     */
    private const MAX_SOURCE_PIXELS = 20_000_000;

    /** @var list<string> */
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
    ];

    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'avif'];

    /** @var array<string, string> */
    private const MIME_ALIASES = [
        'image/jpg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
        'image/x-png' => 'image/png',
        'image/x-webp' => 'image/webp',
    ];

    /**
     * Extensions qui ne doivent jamais apparaître, même avant l'extension
     * finale (`photo.php.jpg`). Le SVG est refusé à part, par son type réel.
     *
     * @var list<string>
     */
    private const DANGEROUS_SEGMENTS = [
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'phtm',
        'pht', 'phps', 'phar', 'shtml', 'shtm', 'stm', 'htaccess', 'htpasswd',
        'html', 'htm', 'xhtml', 'js', 'mjs', 'exe', 'sh', 'bat', 'cmd', 'com',
        'cgi', 'pl', 'py', 'rb', 'jsp', 'asp', 'aspx', 'svg', 'svgz',
    ];

    public function sanitize(UploadedFile $file, PhotoKind $kind): ProcessedImage
    {
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw ImageRejected::tooLarge($kind->maxBytes());
        }

        if (! $file->isValid()) {
            throw ImageRejected::storageFailed();
        }

        $size = (int) $file->getSize();

        if ($size <= 0) {
            throw ImageRejected::missing();
        }

        if ($size > $kind->maxBytes()) {
            throw ImageRejected::tooLarge($kind->maxBytes());
        }

        $originalName = (string) $file->getClientOriginalName();

        if (! $this->hasSafeName($originalName)) {
            throw ImageRejected::invalidFileName();
        }

        $path = $file->getRealPath();

        if ($path === false) {
            throw ImageRejected::storageFailed();
        }

        // L'en-tête suffit pour borner les pixels avant de charger l'image en
        // mémoire : un fichier de 25 Mo peut décoder en plusieurs centaines de
        // mégaoctets.
        $header = (string) file_get_contents($path, false, null, 0, 512 * 1024);
        $headerInfo = @getimagesizefromstring($header);

        if ($headerInfo === false) {
            throw ImageRejected::invalidMime();
        }

        $width = (int) $headerInfo[0];
        $height = (int) $headerInfo[1];

        if ($width < 1 || $height < 1 || ($width * $height) > self::MAX_SOURCE_PIXELS) {
            throw ImageRejected::invalidDimensions();
        }

        $mime = $this->detectMime($path);

        if ($mime === null) {
            throw ImageRejected::invalidMime();
        }

        $contents = (string) file_get_contents($path);
        $source = @imagecreatefromstring($contents);

        // La chaîne source peut peser 25 Mo : la libérer avant la rotation
        // EXIF et le réencodage garde le pic mémoire sous la limite du conteneur.
        unset($contents);

        if (! $source instanceof GdImage) {
            throw ImageRejected::invalidMime();
        }

        $targetPath = null;

        try {
            if ($mime === 'image/jpeg') {
                $oriented = $this->orient($source, $path);

                if ($oriented !== $source) {
                    imagedestroy($source);
                    $source = $oriented;
                }
            }

            $resized = $this->resize($source, $kind->maxDimension());

            if ($resized !== $source) {
                imagedestroy($source);
                $source = $resized;
            }

            $targetPath = $this->temporaryWebpPath();
            $this->preserveAlpha($source);

            if (! imagewebp($source, $targetPath, 82)) {
                @unlink($targetPath);

                throw ImageRejected::storageFailed();
            }

            $outputSize = filesize($targetPath);

            if ($outputSize === false || $outputSize <= 0) {
                @unlink($targetPath);

                throw ImageRejected::storageFailed();
            }

            $base = $kind->fileBase();

            return new ProcessedImage(
                $targetPath,
                $base.'-'.Str::uuid().'.webp',
                $base,
                imagesx($source),
                imagesy($source),
                (int) $outputSize,
            );
        } catch (\Throwable $exception) {
            if ($targetPath !== null) {
                @unlink($targetPath);
            }

            throw $exception;
        } finally {
            imagedestroy($source);
        }
    }

    /**
     * Type MIME réel, normalisé. `null` si le format n'est pas accepté.
     */
    private function detectMime(string $path): ?string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);

        if (! is_string($mime) || $mime === '') {
            return null;
        }

        $mime = self::MIME_ALIASES[$mime] ?? $mime;

        return in_array($mime, self::ALLOWED_MIME_TYPES, true) ? $mime : null;
    }

    /**
     * Applique l'orientation EXIF d'un JPEG avant de supprimer ses métadonnées.
     */
    private function orient(GdImage $image, string $path): GdImage
    {
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            2 => $this->flip($image, IMG_FLIP_HORIZONTAL),
            3 => $this->rotate($image, 180),
            4 => $this->flip($image, IMG_FLIP_VERTICAL),
            5 => $this->flip($this->rotate($image, 270), IMG_FLIP_HORIZONTAL),
            6 => $this->rotate($image, 270),
            7 => $this->flip($this->rotate($image, 90), IMG_FLIP_HORIZONTAL),
            8 => $this->rotate($image, 90),
            default => $image,
        };

        return $rotated;
    }

    private function rotate(GdImage $image, int $angle): GdImage
    {
        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    private function resize(GdImage $image, int $maxDimension): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width <= $maxDimension && $height <= $maxDimension) {
            return $image;
        }

        $scale = min($maxDimension / $width, $maxDimension / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);

        if (! $target instanceof GdImage) {
            throw ImageRejected::storageFailed();
        }

        // Fond transparent conservé pour les logos PNG et WebP.
        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);

        if ($transparent !== false) {
            imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $transparent);
        }

        imagealphablending($target, true);
        imagecopyresampled(
            $target,
            $image,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        return $target;
    }

    private function preserveAlpha(GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }

    private function temporaryWebpPath(): string
    {
        // `tempnam` crée déjà le fichier en 0600 : on écrit directement dedans.
        // L'ancienne séquence unlink puis touch rouvrait une course de lien
        // symbolique dans un répertoire temporaire partagé.
        $temporary = tempnam(sys_get_temp_dir(), 'nudf-photo-');

        if ($temporary === false) {
            throw ImageRejected::storageFailed();
        }

        if (! @chmod($temporary, 0600)) {
            @unlink($temporary);

            throw ImageRejected::storageFailed();
        }

        return $temporary;
    }

    private function hasSafeName(string $name): bool
    {
        if ($name === '' || strlen($name) > 255) {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            return false;
        }

        if (str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, '..')) {
            return false;
        }

        $lower = mb_strtolower($name);
        $parts = explode('.', $lower);

        if (count($parts) < 2) {
            return false;
        }

        $extension = (string) array_pop($parts);

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return false;
        }

        foreach ($parts as $part) {
            if (in_array($part, self::DANGEROUS_SEGMENTS, true)) {
                return false;
            }
        }

        return true;
    }
}
