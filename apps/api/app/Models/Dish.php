<?php

namespace App\Models;

use Database\Factories\DishFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dish extends Model
{
    /** @use HasFactory<DishFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'restaurant_id',
        'category_id',
        'name',
        'description',
        'price',
        'image',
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

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
