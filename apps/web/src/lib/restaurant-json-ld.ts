import type { MenuResponse, Restaurant } from "@nudf/shared-types";
import { restaurantDetailUrl, siteUrlFromEnv } from "@/lib/seo";

/**
 * JSON-LD public d'une fiche (#46) : restaurant et menu publiés, sans note ni
 * nombre d'avis. Les notes de démonstration (#49) restent fictives et ne
 * doivent jamais produire d'`aggregateRating`. Aucun champ du lien magique
 * n'entre ici.
 */

export interface RestaurantJsonLdOptions {
  restaurant: Restaurant;
  menu?: MenuResponse;
  locale: string;
}

function priceOffer(price: number): Record<string, unknown> {
  return {
    "@type": "Offer",
    price: (price / 100).toFixed(2),
    priceCurrency: "XOF",
  };
}

function menuJsonLd(menu: MenuResponse): Record<string, unknown> {
  return {
    "@type": "Menu",
    hasMenuSection: menu.categories.map(({ category, dishes }) => ({
      "@type": "MenuSection",
      name: category.name,
      hasMenuItem: dishes.map((dish) => ({
        "@type": "MenuItem",
        name: dish.name,
        ...(dish.description !== null
          ? { description: dish.description }
          : {}),
        offers: priceOffer(dish.price),
      })),
    })),
  };
}

export function buildRestaurantJsonLd(
  { restaurant, menu, locale }: RestaurantJsonLdOptions,
  base: string = siteUrlFromEnv(),
): Record<string, unknown> {
  return {
    "@context": "https://schema.org",
    "@type": "Restaurant",
    name: restaurant.name,
    url: restaurantDetailUrl(locale, restaurant.slug, base),
    ...(restaurant.cuisine_type !== null
      ? { servesCuisine: restaurant.cuisine_type }
      : {}),
    ...(restaurant.address !== null
      ? {
          address: {
            "@type": "PostalAddress",
            streetAddress: restaurant.address,
            ...(restaurant.city !== null
              ? { addressLocality: restaurant.city }
              : {}),
            addressCountry: restaurant.country,
          },
        }
      : {}),
    ...(restaurant.phone !== null
      ? { telephone: restaurant.phone }
      : {}),
    ...(menu !== undefined ? { hasMenu: menuJsonLd(menu) } : {}),
  };
}

/**
 * Sérialise un JSON-LD sans laisser `</script>` sortir de la balise
 * (XSS stocké via un nom de restaurant ou de plat).
 */
export function serializeJsonLd(value: unknown): string {
  return JSON.stringify(value).replace(
    /[<>&\u2028\u2029]/g,
    (character) =>
      `\\u${character.charCodeAt(0).toString(16).padStart(4, "0")}`,
  );
}
