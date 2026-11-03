<?php

namespace App\MagicLink;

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
 *
 * Les URLs d'action reçoivent un MagicLink, dont l'expiration n'est jamais
 * nulle : aucun appelant ne peut fabriquer un lien permanent par erreur.
 */
class MagicLinkGenerator
{
    /**
     * Expiration par défaut : maintenant + `magic_link.days` jours (ADR-010).
     */
    public function defaultExpiresAt(): CarbonInterface
    {
        return now()->addDays((int) config('magic_link.days', 30));
    }

    /**
     * URL web ouvrant l'écran du Restaurateur ; sa signature est celle de la
     * route de lecture, que la page transmet à l'API.
     */
    public function webUrl(Restaurant $restaurant): string
    {
        return $this->webUrlFor(new MagicLink($restaurant, $this->defaultExpiresAt()));
    }

    private function webUrlFor(MagicLink $link): string
    {
        return sprintf(
            '%s/%s/r/%s?%s',
            $this->webBaseUrl(),
            $this->webLocale(),
            $link->restaurant->slug,
            $this->readSignatureQuery($link),
        );
    }

    /**
     * Requête signée de la route de lecture : le lien web reprend exactement
     * cette signature et cette expiration, que la page transmet à l'API
     * (cf. ADR-010, ticket #33). Point de passage unique : tout paramètre
     * ajouté à `readUrl` se propage au lien web au lieu de diverger.
     */
    private function readSignatureQuery(MagicLink $link): string
    {
        return (string) parse_url($this->readUrl($link), PHP_URL_QUERY);
    }

    /**
     * URL signée de la route de lecture (GET /api/v1/r/{slug}).
     */
    public function readUrl(MagicLink $link): string
    {
        return URL::signedRoute(
            'api.v1.r.show',
            ['restaurant' => $link->restaurant->slug],
            $link->expiresAt,
        );
    }

    /**
     * URL signée confirmant le menu du jour (POST existant).
     */
    public function verifyUrl(MagicLink $link): string
    {
        return URL::signedRoute(
            'api.v1.r.verify',
            ['restaurant' => $link->restaurant->slug],
            $link->expiresAt,
        );
    }

    /**
     * URL signée basculant la disponibilité d'un plat (PATCH existant).
     */
    public function toggleUrl(MagicLink $link, Dish $dish): string
    {
        return URL::signedRoute('api.v1.r.toggle-dish', [
            'restaurant' => $link->restaurant->slug,
            'dish' => $dish->id,
        ], $link->expiresAt);
    }

    private function webBaseUrl(): string
    {
        return rtrim((string) config('magic_link.web_url'), '/');
    }

    private function webLocale(): string
    {
        return trim((string) config('magic_link.web_locale', 'fr'), '/');
    }
}
