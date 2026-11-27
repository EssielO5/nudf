<?php

declare(strict_types=1);

namespace App\Support\Media;

use Illuminate\Support\Facades\URL;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * URLs signées des photos (ticket #63).
 *
 * Le disque média est privé : un fichier n'est jamais servi par un chemin
 * public devinable. L'URL stockée dans la colonne de contrat est relative et
 * porte une signature HMAC permanente, donc indépendante de l'hôte : changer
 * APP_URL ne casse pas les photos déjà publiées. La route vérifie la
 * signature avant de lire le fichier.
 *
 * La signature dérive de la clé applicative par HKDF, avec un domaine dédié :
 * elle ne réutilise pas directement APP_KEY comme clé HMAC. Une rotation
 * d'APP_KEY rend les anciennes URLs invalides ; `php artisan media:resign`
 * les régénère depuis les médias.
 */
final class MediaUrl
{
    private const PREFIX = '/api/v1/media/';

    private const KEY_INFO = 'nudf-media-url-v1';

    public static function relative(Media $media): string
    {
        $uuid = (string) $media->uuid;
        $fileName = (string) $media->file_name;

        return self::path($media).'?signature='.self::signature($uuid, $fileName);
    }

    /**
     * Chemin public sans signature, pour reconnaître la ligne référencée par
     * une colonne lors d'une rotation de clé.
     */
    public static function path(Media $media): string
    {
        return self::PREFIX
            .rawurlencode((string) $media->uuid).'/'
            .rawurlencode((string) $media->file_name);
    }

    /**
     * Rend absolue une URL relative stockée, sans resigner.
     *
     * Une valeur déjà absolue (ancienne donnée ou fournisseur externe) est
     * rendue inchangée.
     */
    public static function absolute(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! str_starts_with($value, self::PREFIX)) {
            return $value;
        }

        return URL::to($value);
    }

    public static function verify(string $uuid, string $fileName, ?string $signature): bool
    {
        if ($signature === null || $signature === '') {
            return false;
        }

        return hash_equals(self::signature($uuid, $fileName), $signature);
    }

    private static function signature(string $uuid, string $fileName): string
    {
        return hash_hmac('sha256', 'media|'.$uuid.'|'.$fileName, self::key());
    }

    private static function key(): string
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('APP_KEY est requis pour signer les médias.');
        }

        return hash_hkdf('sha256', $key, 0, self::KEY_INFO);
    }
}
