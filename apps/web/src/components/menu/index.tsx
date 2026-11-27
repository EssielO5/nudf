import type {
  MenuResponse,
  RestaurantMenuVariant,
} from "@nudf/shared-types";
import type { ComponentType } from "react";
import { SectionsMenu } from "@/components/menu/sections";
import { ColumnsMenu } from "@/components/menu/columns";
import { AccordionMenu } from "@/components/menu/accordion";
import type { CartRestaurant } from "@/lib/cart";

interface MenuVariantProps {
  menu: MenuResponse;
  restaurant: CartRestaurant;
}

/**
 * Mapping fermé variante vers composant (#50). Chaque valeur du contrat API a
 * son rendu ; le repli en sections protège un appel direct inattendu.
 */
export const MENU_VARIANT_COMPONENTS = {
  sections: SectionsMenu,
  columns: ColumnsMenu,
  accordion: AccordionMenu,
} satisfies Record<RestaurantMenuVariant, ComponentType<MenuVariantProps>>;

export function RestaurantMenu({
  menu,
  variant,
  restaurant,
}: {
  menu: MenuResponse;
  variant: RestaurantMenuVariant;
  restaurant: CartRestaurant;
}): React.JSX.Element {
  const Component = MENU_VARIANT_COMPONENTS[variant];

  return <Component menu={menu} restaurant={restaurant} />;
}
