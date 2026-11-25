<?php

namespace App\Models;

use App\Enums\RestaurantCardVariant;
use App\Enums\RestaurantMenuVariant;
use App\Enums\RestaurantOnboardingStatus;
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
        'onboarding_status',
        'onboarding_reason',
        'onboarding_reviewed_at',
        'onboarding_reviewed_by',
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
            'onboarding_status' => RestaurantOnboardingStatus::class,
            'onboarding_reviewed_at' => 'datetime',
            'rating_average' => 'float',
            'rating_count' => 'integer',
            'menu_updated_at' => 'datetime',
        ];
    }

    /**
     * Une fiche n'est publique que si elle est approuvée et active (ADR-027).
     */
    public function isPubliclyVisible(): bool
    {
        return $this->onboarding_status === RestaurantOnboardingStatus::Approved
            && (bool) $this->is_active;
    }

    /**
     * Applique une décision admin sur la fiche (ticket #60).
     *
     * Le contrôle de transition et la sauvegarde restent au contrôleur ; ce
     * point unique évite que trois actions recopient les mêmes champs.
     */
    public function applyOnboardingDecision(
        RestaurantOnboardingStatus $status,
        ?string $reason,
        User $admin,
    ): void {
        $this->onboarding_status = $status;
        $this->onboarding_reason = $reason;
        $this->onboarding_reviewed_at = now();
        $this->onboarding_reviewed_by = (int) $admin->getKey();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function onboardingReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'onboarding_reviewed_by');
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
