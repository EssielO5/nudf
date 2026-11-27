import { useTranslations } from "next-intl";
import type { MenuResponse } from "@nudf/shared-types";
import { MenuCategoryNav } from "@/components/menu/menu-category-nav";
import { MenuDishList } from "@/components/menu/menu-dish-list";
import type { CartRestaurant } from "@/lib/cart";

/**
 * Variante historique (#50) : les catégories se suivent en une colonne, avec
 * un accès rapide collant. Elle reste le repli de toutes les autres variantes.
 */
export function SectionsMenu({
  menu,
  restaurant,
}: {
  menu: MenuResponse;
  restaurant: CartRestaurant;
}): React.JSX.Element {
  const t = useTranslations("Restaurants");

  return (
    <div data-menu-variant="sections">
      <MenuCategoryNav
        categories={menu.categories}
        label={t("menu_jump")}
      />
      <section aria-label={t("menu_title")}>
        <h2 className="mb-4 font-display text-3xl font-bold">
          {t("menu_title")}
        </h2>
        <div className="flex flex-col gap-7">
          {menu.categories.map(({ category, dishes }) => (
            <div
              key={category.id}
              id={`cat-${category.id}`}
              className="min-w-0 scroll-mt-32"
            >
              <h3 className="mb-2 break-words font-display text-xl font-bold">
                {category.name}
              </h3>
              <MenuDishList
                dishes={dishes}
                unavailableLabel={t("unavailable")}
                allergensLabel={t("allergens_label")}
                restaurant={restaurant}
              />
            </div>
          ))}
        </div>
      </section>
    </div>
  );
}
