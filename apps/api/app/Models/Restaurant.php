<?php

namespace App\Models;

use App\Enums\RestaurantCardVariant;
use App\Enums\RestaurantMenuVariant;
use Database\Factories\RestaurantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Restaurant extends Model
{
    /** @use HasFactory<RestaurantFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'owner_id',
        'name',
        'slug',
        'description',
        'phone',
        'email',
        'address',
        'city',
        'country',
        'cuisine_type',
        'price_range',
        'cover_image',
        'logo',
        'opening_hours',
        'is_verified',
        'is_active',
        'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'opening_hours' => 'array',
            'is_verified' => 'boolean',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
            'card_variant' => RestaurantCardVariant::class,
            'menu_variant' => RestaurantMenuVariant::class,
            'rating_average' => 'float',
            'rating_count' => 'integer',
            'menu_updated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('display_order');
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }
}
