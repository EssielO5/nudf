<?php

namespace App\Services;

use App\Models\Dish;
use App\Models\Restaurant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/**
 * Génération centralisée des liens magiques restaurateur (ADR-010).
 *
 * Le lien livré au Restaurateur est une URL web (/fr/r/{slug}) qui reprend
 * la signature et l'expiration de la route de lecture API, que la page
 * transmet ensuite à l'API. Réutilisé par `restaurant:link` et par les
 * emails de relance J+7 / J+14 (tickets #33 et #35).
 */
class MagicLinkGenerator
{
    /**
     * Expiration par défaut : maintenant + `magic_link.days` jours.
     */
    public function expiresAt(?int $days = null): CarbonInterface
    {
        return now()->addDays($days ?? (int) config('magic_link.days', 30));
    }

    /**
     * URL web ouvrant l'écran du Restaurateur ; sa signature est celle de la
     * route de lecture, que la page transmet à l'API.
     */
    public function webUrl(Restaurant $restaurant, ?CarbonInterface $expiresAt = null): string
    {
        $query = (string) parse_url(
            $this->readUrl($restaurant, $expiresAt ?? $this->expiresAt()),
            PHP_URL_QUERY,
        );

        return sprintf('%s/fr/r/%s?%s', $this->webBaseUrl(), $restaurant->slug, $query);
    }

    /**
     * URL signée de la route de lecture (GET /api/v1/r/{slug}).
     */
    public function readUrl(Restaurant $restaurant, CarbonInterface $expiresAt): string
    {
        return URL::signedRoute('api.v1.r.show', ['restaurant' => $restaurant->slug], $expiresAt);
    }

    /**
     * URL signée confirmant le menu du jour (POST existant).
     * L'expiration est exactement celle du lien de lecture : null si le lien
     * n'en a pas (AC 5 du ticket #33).
     */
    public function verifyUrl(Restaurant $restaurant, ?CarbonInterface $expiresAt): string
    {
        return URL::signedRoute('api.v1.r.verify', ['restaurant' => $restaurant->slug], $expiresAt);
    }

    /**
     * URL signée basculant la disponibilité d'un plat (PATCH existant).
     * L'expiration est exactement celle du lien de lecture (AC 5 du #33).
     */
    public function toggleUrl(Restaurant $restaurant, Dish $dish, ?CarbonInterface $expiresAt): string
    {
        return URL::signedRoute('api.v1.r.toggle-dish', [
            'restaurant' => $restaurant->slug,
            'dish' => $dish->id,
        ], $expiresAt);
    }

    private function webBaseUrl(): string
    {
        return rtrim((string) config('magic_link.web_url'), '/');
    }
}
