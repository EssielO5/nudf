<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Restaurant;
use Illuminate\Support\Str;

/**
 * Slug public unique d'un restaurant (ticket #60).
 *
 * Le slug est calculé côté serveur à partir du nom, jamais fourni par le
 * client. Une fiche supprimée en douceur garde son slug : l'unicité est
 * vérifiée avec les fiches supprimées.
 */
final class RestaurantSlug
{
    public static function fromName(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'restaurant';
        }

        // 200 caractères en base : on garde de la place pour un suffixe.
        $base = mb_substr($base, 0, 190);

        $candidate = $base;
        $suffix = 2;

        while (Restaurant::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
