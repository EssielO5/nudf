"use client";

import { useState } from "react";
import type {
  RestaurateurDish,
  RestaurateurMenuCategory,
  RestaurateurScreenResponse,
} from "@nudf/shared-types";
import {
  confirmMenu,
  toggleDishAvailability,
} from "@/lib/restaurateur-actions";
import {
  ConfirmMenuSection,
  type ConfirmMenuState,
} from "./confirm-menu-section";
import { RestaurateurHeader } from "./restaurateur-header";
import { RestaurateurMenu } from "./restaurateur-menu";
import { RestaurateurStats } from "./restaurateur-stats";

interface RestaurateurScreenProps {
  locale: string;
  screen: RestaurateurScreenResponse;
}

/**
 * Écran restaurateur mobile-first (#34) : état et écritures ici, présentation
 * dans les composants voisins. Aucun compte, aucun dashboard.
 *
 * Les écritures ne sont jamais optimistes : un plat garde son état précédent
 * pendant l'appel et le conserve si l'API échoue. La fraîcheur affichée vient
 * uniquement de la réponse de `verify`.
 */
export function RestaurateurScreen({
  locale,
  screen,
}: RestaurateurScreenProps): React.JSX.Element {
  const { restaurant } = screen;

  const [freshnessDays, setFreshnessDays] = useState<number | null>(
    restaurant.freshness_days,
  );
  const [menuUpdatedAt, setMenuUpdatedAt] = useState<string | null>(
    restaurant.menu_updated_at,
  );
  const [categories, setCategories] = useState<RestaurateurMenuCategory[]>(
    screen.categories,
  );
  const [confirmState, setConfirmState] = useState<ConfirmMenuState>("idle");
  const [pendingDishes, setPendingDishes] = useState<ReadonlySet<number>>(
    () => new Set(),
  );
  const [toggleError, setToggleError] = useState(false);

  async function handleConfirm(): Promise<void> {
    if (confirmState === "pending") {
      return;
    }

    setConfirmState("pending");
    try {
      const result = await confirmMenu(screen.verify_url);
      setFreshnessDays(result.restaurant.freshness_days);
      setMenuUpdatedAt(result.restaurant.menu_updated_at);
      setConfirmState("success");
    } catch {
      setConfirmState("error");
    }
  }

  async function handleToggle(dish: RestaurateurDish): Promise<void> {
    if (pendingDishes.has(dish.id)) {
      return;
    }

    setToggleError(false);
    setPendingDishes((current) => new Set(current).add(dish.id));

    try {
      const result = await toggleDishAvailability(dish.toggle_url);
      setCategories((current) =>
        current.map((entry) => ({
          ...entry,
          dishes: entry.dishes.map((item) =>
            item.id === result.dish.id
              ? { ...item, is_available: result.dish.is_available }
              : item,
          ),
        })),
      );
    } catch {
      setToggleError(true);
    } finally {
      setPendingDishes((current) => {
        const next = new Set(current);
        next.delete(dish.id);
        return next;
      });
    }
  }

  return (
    <main className="container max-w-3xl py-6 sm:py-10">
      <RestaurateurHeader
        restaurant={restaurant}
        locale={locale}
        freshnessDays={freshnessDays}
        menuUpdatedAt={menuUpdatedAt}
      />
      <RestaurateurStats restaurant={restaurant} />
      <ConfirmMenuSection
        state={confirmState}
        onConfirm={() => void handleConfirm()}
      />
      <RestaurateurMenu
        categories={categories}
        pendingDishes={pendingDishes}
        toggleError={toggleError}
        onToggle={(dish) => void handleToggle(dish)}
      />
    </main>
  );
}
