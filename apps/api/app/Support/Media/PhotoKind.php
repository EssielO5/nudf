<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Audit\AuditEventType;

/**
 * Les trois photos gérées par le restaurateur (ticket #63).
 *
 * Chaque type porte sa collection Spatie, sa limite, sa colonne de contrat et
 * ses événements d'audit. Un seul point de vérité : le contrôleur et le
 * gestionnaire de médias ne peuvent pas diverger sur une limite ou un nom.
 */
enum PhotoKind: string
{
    case RestaurantCover = 'restaurant_cover';
    case RestaurantLogo = 'restaurant_logo';
    case DishPhoto = 'dish_photo';

    public function collection(): string
    {
        return match ($this) {
            self::RestaurantCover => 'cover',
            self::RestaurantLogo => 'logo',
            self::DishPhoto => 'photo',
        };
    }

    /**
     * Collection temporaire du remplacement (ticket #63, revue).
     *
     * Le nouveau fichier y est ajouté avant de toucher la colonne publique.
     * Si la sauvegarde échoue, l'ancien média et son fichier restent intacts.
     */
    public function stagingCollection(): string
    {
        return $this->collection().'_staging';
    }

    /**
     * Préfixe du nom de fichier publié, sans aucune donnée du nom client.
     */
    public function fileBase(): string
    {
        return match ($this) {
            self::RestaurantCover => 'cover',
            self::RestaurantLogo => 'logo',
            self::DishPhoto => 'dish',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::RestaurantCover => 'cover_image',
            self::RestaurantLogo => 'logo',
            self::DishPhoto => 'image',
        };
    }

    public function maxBytes(): int
    {
        return match ($this) {
            // Contrat UPLOAD_FILE_TOO_LARGE : 5 Mo pour un plat, 25 Mo pour
            // la couverture et le logo (docs/annexes/error-codes.md).
            self::DishPhoto => 5 * 1024 * 1024,
            self::RestaurantCover, self::RestaurantLogo => 25 * 1024 * 1024,
        };
    }

    public function maxDimension(): int
    {
        return match ($this) {
            self::RestaurantCover => 2000,
            self::RestaurantLogo => 512,
            self::DishPhoto => 1600,
        };
    }

    public function uploadedEvent(): AuditEventType
    {
        return match ($this) {
            self::RestaurantCover => AuditEventType::RestaurantCoverUploaded,
            self::RestaurantLogo => AuditEventType::RestaurantLogoUploaded,
            self::DishPhoto => AuditEventType::DishPhotoUploaded,
        };
    }

    public function deletedEvent(): AuditEventType
    {
        return match ($this) {
            self::RestaurantCover => AuditEventType::RestaurantCoverDeleted,
            self::RestaurantLogo => AuditEventType::RestaurantLogoDeleted,
            self::DishPhoto => AuditEventType::DishPhotoDeleted,
        };
    }

    /**
     * Collections servies par la route publique signée.
     *
     * @return list<string>
     */
    public static function publicCollections(): array
    {
        return array_map(
            static fn (self $kind): string => $kind->collection(),
            self::cases(),
        );
    }

    /**
     * Collections de préparation, jamais servies publiquement.
     *
     * @return list<string>
     */
    public static function stagingCollections(): array
    {
        return array_map(
            static fn (self $kind): string => $kind->stagingCollection(),
            self::cases(),
        );
    }

    public static function fromCollection(string $collection): ?self
    {
        foreach (self::cases() as $kind) {
            if ($kind->collection() === $collection) {
                return $kind;
            }
        }

        return null;
    }
}
