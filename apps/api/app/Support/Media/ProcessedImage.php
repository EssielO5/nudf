<?php

declare(strict_types=1);

namespace App\Support\Media;

/**
 * Photo réencodée prête à être confiée à la médiathèque (ticket #63).
 *
 * Le chemin pointe un fichier temporaire : l'appelant doit le supprimer après
 * `addMedia()`, que l'opération réussisse ou échoue.
 */
final class ProcessedImage
{
    public function __construct(
        public readonly string $path,
        public readonly string $fileName,
        public readonly string $name,
        public readonly int $width,
        public readonly int $height,
        public readonly int $size,
    ) {}
}
