<?php

namespace App\Models;

use App\Enums\RestaurantCardVariant;
use App\Enums\RestaurantMenuVariant;
use App\Enums\RestaurantOnboardingStatus;
use Database\Factories\RestaurantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Restaurant extends Model implements HasMedia
{
    /** @use HasFactory<RestaurantFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    /**
     * Champs métier modifiables par un formulaire.
     *
     * Les champs de propriété, de publication, de vérification et
     * d'onboarding restent hors du mass assignment : le contrôleur, le
     * seeder et la factory les posent explicitement par `forceFill()` ou par
     * affectation directe (ADR-027, revue sécurité #60).
     */
    protected $fillable = [
        'name',
        'description',
        'phone',
        'email',
        'address',
        'city',
        'country',
        'cuisine_type',
        'price_range',
        'delivery_fee',
        'opening_hours',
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
            'delivery_fee' => 'integer',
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
     * Jours entiers depuis la dernière vérification du menu (ADR-010).
     * `null` quand le menu n'a jamais été vérifié.
     */
    public function freshnessDays(): ?int
    {
        if ($this->menu_updated_at === null) {
            return null;
        }

        return (int) abs(
            now()->startOfDay()->diffInDays(
                (clone $this->menu_updated_at)->startOfDay(),
            ),
        );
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

    /**
     * Photos de la fiche (ticket #63) : une seule couverture et un seul logo.
     *
     * Le disque est privé (`config/media-library.php`) et l'URL publique
     * passe par la route signée `api.v1.media.show`.
     */
    public function registerMediaCollections(): void
    {
        // Seul le sanitizer écrit dans ces collections, et il produit du WebP.
        // La contrainte est répétée au niveau du modèle pour qu'un futur
        // import, seeder ou formulaire ne puisse pas y déposer un SVG ou un GIF.
        $this->addMediaCollection('cover')
            ->singleFile()
            ->acceptsMimeTypes(['image/webp']);
        $this->addMediaCollection('logo')
            ->singleFile()
            ->acceptsMimeTypes(['image/webp']);
        // Collections de préparation du remplacement atomique (ticket #63).
        // Elles ne sont jamais exposées par la route publique.
        $this->addMediaCollection('cover_staging')
            ->singleFile()
            ->acceptsMimeTypes(['image/webp']);
        $this->addMediaCollection('logo_staging')
            ->singleFile()
            ->acceptsMimeTypes(['image/webp']);
    }

    /**
     * Une suppression définitive purge les fichiers et leurs lignes media,
     * pour ne pas laisser d'URL signée orpheline (revue #63).
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (Restaurant $restaurant): void {
            // La cascade SQL supprime les plats sans déclencher leurs
            // événements Eloquent : leurs photos seraient laissées sur le
            // disque. On les purge explicitement avant la fiche.
            foreach ($restaurant->dishes()->withTrashed()->get() as $dish) {
                $dish->clearMediaCollection('photo');
                $dish->clearMediaCollection('photo_staging');
            }

            $restaurant->clearMediaCollection('cover');
            $restaurant->clearMediaCollection('logo');
            $restaurant->clearMediaCollection('cover_staging');
            $restaurant->clearMediaCollection('logo_staging');
        });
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

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Abonnement actif courant (ADR-033).
     *
     * L'index unique partiel garantit qu'il n'y en a qu'un. Une fiche sans
     * ligne active reste utilisable : le service d'abonnement lui applique le
     * plan gratuit par défaut.
     */
    public function activeSubscription(): HasOne
    {
        // Le filtre doit vivre dans la sous-requête `ofMany` : un simple
        // `where` avant `latestOfMany` ne s'applique qu'à la requête externe
        // et une ligne inactive plus récente masquerait l'abonnement actif.
        return $this->hasOne(Subscription::class)
            ->ofMany(
                ['id' => 'MAX'],
                static fn (Builder $query): Builder => $query->where('is_active', true),
            );
    }
}
