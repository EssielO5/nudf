import { useTranslations } from "next-intl";
import type { MenuResponse } from "@nudf/shared-types";
import { MenuCategoryNav } from "@/components/menu/menu-category-nav";
import { MenuDishList } from "@/components/menu/menu-dish-list";
import type { CartRestaurant } from "@/lib/cart";

/**
 * Variante deux colonnes (#50) : mêmes catégories, même ordre, mais une
 * lecture plus courte sur ordinateur. Une seule colonne sur mobile.
 */
export function ColumnsMenu({
  menu,
  restaurant,
}: {
  menu: MenuResponse;
  restaurant: CartRestaurant;
}): React.JSX.Element {
  const t = useTranslations("Restaurants");

  return (
    <div data-menu-variant="columns">
      <MenuCategoryNav
        categories={menu.categories}
        label={t("menu_jump")}
      />
      <section aria-label={t("menu_columns_label")}>
        <h2 className="mb-4 font-display text-3xl font-bold">
          {t("menu_title")}
        </h2>
        <div className="grid gap-x-8 gap-y-7 md:grid-cols-2">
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
