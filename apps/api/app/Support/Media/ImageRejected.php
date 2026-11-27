<?php

declare(strict_types=1);

namespace App\Support\Media;

use RuntimeException;

/**
 * Refus d'une photo avant stockage (ticket #63).
 *
 * L'exception porte le code, le statut et les détails du catalogue d'erreurs
 * (`docs/annexes/error-codes.md`) : le contrôleur la traduit en réponse
 * uniforme sans réimplémenter les cas.
 */
final class ImageRejected extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    private function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function tooLarge(int $maxBytes): self
    {
        $megabytes = (int) round($maxBytes / 1024 / 1024);

        return new self(
            'UPLOAD_FILE_TOO_LARGE',
            'Fichier trop volumineux.',
            413,
            ['photo' => ['La taille maximale est de '.$megabytes.' Mo.']],
        );
    }

    public static function invalidMime(): self
    {
        return new self(
            'UPLOAD_INVALID_MIME',
            'Type de fichier non supporté.',
            415,
            ['photo' => ['Formats acceptés : JPEG, PNG, WebP et AVIF.']],
        );
    }

    public static function invalidFileName(): self
    {
        return new self(
            'VALIDATION_FAILED',
            'Le nom du fichier est invalide.',
            422,
            ['photo' => ['Le nom du fichier contient une extension interdite.']],
        );
    }

    public static function invalidDimensions(): self
    {
        return new self(
            'VALIDATION_FAILED',
            'Les dimensions de l\'image sont invalides.',
            422,
            ['photo' => ['L\'image dépasse la résolution maximale acceptée.']],
        );
    }

    public static function quotaExceeded(int $maxBytes): self
    {
        $megabytes = (int) round($maxBytes / 1024 / 1024);

        return new self(
            'VALIDATION_FAILED',
            'Quota de photos atteint.',
            422,
            ['photo' => ['Le quota de photos du restaurant est atteint ('.$megabytes.' Mo). Supprimez une photo avant d\'en ajouter une autre.']],
        );
    }

    public static function missing(): self
    {
        return new self(
            'VALIDATION_FAILED',
            'Aucune photo n\'a été envoyée.',
            422,
            ['photo' => ['Choisissez une photo.']],
        );
    }

    public static function storageFailed(): self
    {
        return new self(
            'UPLOAD_FAILED',
            'Échec de l\'upload. Réessayez.',
            502,
        );
    }
}
