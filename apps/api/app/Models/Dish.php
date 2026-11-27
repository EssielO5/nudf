<?php

namespace App\Models;

use Database\Factories\DishFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Dish extends Model implements HasMedia
{
    /** @use HasFactory<DishFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    protected $fillable = [
        'restaurant_id',
        'category_id',
        'name',
        'description',
        'price',
        'ingredients',
        'allergens',
        'is_available',
        'is_featured',
        'preparation_time',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'ingredients' => 'array',
            'allergens' => 'array',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'preparation_time' => 'integer',
        ];
    }

    /**
     * Photo du plat (ticket #63) : une seule image, sur le disque privé.
     */
    public function registerMediaCollections(): void
    {
        // Le sanitizer est le seul écrivain et produit du WebP.
        $this->addMediaCollection('photo')
            ->singleFile()
            ->acceptsMimeTypes(['image/webp']);
        // Préparation du remplacement atomique (ticket #63), jamais publique.
        $this->addMediaCollection('photo_staging')
            ->singleFile()
            ->acceptsMimeTypes(['image/webp']);
    }

    /**
     * Une suppression définitive purge la photo et sa ligne media (revue #63).
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (Dish $dish): void {
            $dish->clearMediaCollection('photo');
            $dish->clearMediaCollection('photo_staging');
        });
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
