import { ChevronDown } from "lucide-react";
import { useTranslations } from "next-intl";
import type { MenuResponse } from "@nudf/shared-types";
import { MenuDishList } from "@/components/menu/menu-dish-list";
import type { CartRestaurant } from "@/lib/cart";

/**
 * Variante accordéon (#50) : chaque catégorie est un `<details>` natif. Le
 * clavier, l'ouverture et l'état sont fournis par le navigateur, sans
 * dépendance client ni animation lourde.
 */
export function AccordionMenu({
  menu,
  restaurant,
}: {
  menu: MenuResponse;
  restaurant: CartRestaurant;
}): React.JSX.Element {
  const t = useTranslations("Restaurants");

  return (
    <div data-menu-variant="accordion">
      <section aria-label={t("menu_accordion_label")}>
        <h2 className="mb-4 font-display text-3xl font-bold">
          {t("menu_title")}
        </h2>
        <div className="border-t border-border">
          {menu.categories.map(({ category, dishes }, index) => (
            <details
              key={category.id}
              id={`cat-${category.id}`}
              open={index === 0}
              className="group min-w-0 scroll-mt-24 border-b border-border"
            >
              <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 py-4 [&::-webkit-details-marker]:hidden">
                <h3 className="min-w-0 break-words font-display text-xl font-bold">
                  {category.name}
                </h3>
                <span className="flex shrink-0 items-center gap-3 text-xs font-normal text-muted-foreground">
                  {t("menu_dish_count", { count: dishes.length })}
                  <ChevronDown
                    size={18}
                    aria-hidden="true"
                    className="transition-transform duration-200 group-open:rotate-180 motion-reduce:transition-none"
                  />
                </span>
              </summary>
              <div className="pb-4">
                <MenuDishList
                  dishes={dishes}
                  unavailableLabel={t("unavailable")}
                  allergensLabel={t("allergens_label")}
                  restaurant={restaurant}
                />
              </div>
            </details>
          ))}
        </div>
      </section>
    </div>
  );
}
