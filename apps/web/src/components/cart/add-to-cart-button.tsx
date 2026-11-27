"use client";

import { useEffect, useRef, useState } from "react";
import { Minus, Plus, ShoppingBag, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Dish } from "@nudf/shared-types";
import { useCartStore } from "@/lib/cart-store";
import { CART_MAX_QUANTITY, lineFor, type CartDish, type CartRestaurant } from "@/lib/cart";

interface AddToCartButtonProps {
  restaurant: CartRestaurant;
  dish: Dish;
}

function cartRestaurantFrom(
  restaurant: CartRestaurant,
): CartRestaurant {
  return {
    id: restaurant.id,
    name: restaurant.name,
    slug: restaurant.slug,
    delivery_fee: restaurant.delivery_fee,
  };
}

function cartDishFrom(dish: Dish): CartDish {
  return {
    id: dish.id,
    name: dish.name,
    price: dish.price,
    image: dish.image,
  };
}

/**
 * Contrôle d'ajout au panier d'un plat (ticket #72, ADR-028).
 *
 * Un panier ne contient qu'un restaurant. Un ajout dans un autre restaurant
 * ouvre une confirmation accessible ; il ne vide jamais le panier en
 * silence. Le serveur reste l'autorité sur le prix et la disponibilité.
 */
export function AddToCartButton({
  restaurant,
  dish,
}: AddToCartButtonProps): React.JSX.Element {
  const t = useTranslations("Cart");
  const { cart, hydrated, add, replaceWith, setQuantity, remove } =
    useCartStore();
  const [switchOpen, setSwitchOpen] = useState(false);
  const [lineLimit, setLineLimit] = useState(false);
  const [announcement, setAnnouncement] = useState("");
  const confirmRef = useRef<HTMLButtonElement | null>(null);

  const line = lineFor(cart, dish.id);
  const target = cartRestaurantFrom(restaurant);
  const item = cartDishFrom(dish);

  useEffect(() => {
    if (!switchOpen) {
      return;
    }

    confirmRef.current?.focus();

    function onKeyDown(event: KeyboardEvent): void {
      if (event.key === "Escape") {
        setSwitchOpen(false);
      }
    }

    document.addEventListener("keydown", onKeyDown);

    return () => {
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [switchOpen]);

  function handleAdd(): void {
    if (!dish.is_available) {
      return;
    }

    const result = add(target, item);

    if (result.status === "switch_required") {
      setSwitchOpen(true);
      return;
    }

    if (result.status === "line_limit") {
      setLineLimit(true);
      return;
    }

    setLineLimit(false);
    setAnnouncement(t("added", { name: dish.name }));
  }

  function confirmSwitch(): void {
    replaceWith(target, item);
    setSwitchOpen(false);
    setLineLimit(false);
    setAnnouncement(t("added", { name: dish.name }));
  }

  if (!hydrated) {
    return (
      <span className="inline-flex min-h-11 items-center text-xs text-muted-foreground">
        {t("loading")}
      </span>
    );
  }

  return (
    <div className="flex min-w-0 flex-col items-end gap-2">
      {line === null ? (
        <button
          type="button"
          onClick={handleAdd}
          disabled={!dish.is_available}
          aria-label={t("add_named", { name: dish.name })}
          className="inline-flex min-h-11 items-center gap-1.5 border border-primary px-3 text-xs font-bold text-primary transition-colors hover:bg-primary hover:text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:border-border disabled:text-muted-foreground"
        >
          <ShoppingBag size={14} aria-hidden="true" />
          {t("add")}
        </button>
      ) : (
        <div
          className="inline-flex min-h-11 items-center border border-border"
          role="group"
          aria-label={t("quantity_group", { name: dish.name })}
        >
          <button
            type="button"
            onClick={() => setQuantity(dish.id, line.quantity - 1)}
            disabled={line.quantity <= 1}
            aria-label={t("decrease", { name: dish.name })}
            className="grid h-11 w-11 place-items-center text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40"
          >
            <Minus size={14} aria-hidden="true" />
          </button>
          <span
            className="min-w-8 text-center text-sm font-bold"
            aria-live="polite"
          >
            {line.quantity}
          </span>
          <button
            type="button"
            onClick={() =>
              setQuantity(
                dish.id,
                Math.min(CART_MAX_QUANTITY, line.quantity + 1),
              )
            }
            disabled={line.quantity >= CART_MAX_QUANTITY}
            aria-label={t("increase", { name: dish.name })}
            className="grid h-11 w-11 place-items-center text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40"
          >
            <Plus size={14} aria-hidden="true" />
          </button>
        </div>
      )}

      {line === null ? null : (
        <button
          type="button"
          onClick={() => {
            remove(dish.id);
            setAnnouncement(t("removed", { name: dish.name }));
          }}
          className="inline-flex min-h-9 items-center gap-1 text-xs font-semibold text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          <Trash2 size={12} aria-hidden="true" />
          {t("remove")}
        </button>
      )}

      <span className="sr-only" role="status" aria-live="polite">
        {announcement}
      </span>

      {lineLimit ? (
        <p role="alert" className="text-xs text-destructive">
          {t("line_limit")}
        </p>
      ) : null}

      {switchOpen ? (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby={`switch-title-${dish.id}`}
          className="fixed inset-x-4 bottom-4 z-50 border-2 border-primary bg-background p-5 shadow-xl sm:left-1/2 sm:w-[28rem] sm:-translate-x-1/2"
        >
          <h2
            id={`switch-title-${dish.id}`}
            className="font-display text-lg font-bold"
          >
            {t("switch_title")}
          </h2>
          <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
            {t("switch_body", {
              current: cart?.restaurant.name ?? "",
              next: restaurant.name,
            })}
          </p>
          <div className="mt-4 flex flex-col gap-2 sm:flex-row">
            <button
              ref={confirmRef}
              type="button"
              onClick={confirmSwitch}
              className="inline-flex min-h-11 items-center justify-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("switch_confirm")}
            </button>
            <button
              type="button"
              onClick={() => setSwitchOpen(false)}
              className="inline-flex min-h-11 items-center justify-center border border-border px-4 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("switch_cancel")}
            </button>
          </div>
        </div>
      ) : null}
    </div>
  );
}
