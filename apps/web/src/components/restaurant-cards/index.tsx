import type { RestaurantCardVariant } from "@nudf/shared-types";
import type { ComponentType } from "react";
import { StandardRestaurantCard } from "@/components/restaurant-cards/standard";
import { FeaturedRestaurantCard } from "@/components/restaurant-cards/featured";
import { CompactRestaurantCard } from "@/components/restaurant-cards/compact";
import type { RestaurantCardProps } from "@/components/restaurant-cards/card-parts";

export type { RestaurantCardProps };

/**
 * Mapping fermé variante vers composant (#50). `satisfies` garantit à la
 * compilation que chaque valeur du contrat API a son rendu.
 */
export const RESTAURANT_CARD_COMPONENTS = {
  standard: StandardRestaurantCard,
  featured: FeaturedRestaurantCard,
  compact: CompactRestaurantCard,
} satisfies Record<RestaurantCardVariant, ComponentType<RestaurantCardProps>>;

/**
 * Rend la fiche dans la variante assignée par l'API. Le Zod du web garantit
 * déjà la liste fermée ; le repli standard protège un appel direct.
 */
export function RestaurantCard(props: RestaurantCardProps): React.JSX.Element {
  const Component = RESTAURANT_CARD_COMPONENTS[props.restaurant.card_variant];

  return <Component {...props} />;
}
