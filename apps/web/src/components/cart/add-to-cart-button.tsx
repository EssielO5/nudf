"use client";

import { useEffect, useRef, useState } from "react";
import { Check, ShoppingBag, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Dish } from "@nudf/shared-types";
import { QuantityStepper } from "@/components/cart/quantity-stepper";
import { useCartStore } from "@/lib/cart-store";
import { CART_MAX_QUANTITY, lineFor, type CartDish, type CartRestaurant } from "@/lib/cart";

interface AddToCartButtonProps {
  restaurant: CartRestaurant;
  dish: Dish;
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
  const [feedbackKey, setFeedbackKey] = useState(0);
  const confirmRef = useRef<HTMLButtonElement | null>(null);
  const dialogRef = useRef<HTMLDivElement | null>(null);

  const line = lineFor(cart, dish.id);
  const target = restaurant;
  const item = cartDishFrom(dish);

  // Le repère visuel d'ajout vit moins de deux secondes, sans voler le focus
  // ni bloquer les boutons de quantité. Le texte reste dans la région live.
  useEffect(() => {
    if (feedbackKey === 0) {
      return;
    }

    const timer = window.setTimeout(() => setFeedbackKey(0), 1900);

    return () => window.clearTimeout(timer);
  }, [feedbackKey]);

  useEffect(() => {
    if (!switchOpen) {
      return;
    }

    confirmRef.current?.focus();

    function onKeyDown(event: KeyboardEvent): void {
      if (event.key === "Escape") {
        setSwitchOpen(false);
        return;
      }

      if (event.key !== "Tab") {
        return;
      }

      const dialog = dialogRef.current;

      if (dialog === null) {
        return;
      }

      const focusable = Array.from(
        dialog.querySelectorAll<HTMLElement>(
          'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ),
      );

      if (focusable.length === 0) {
        return;
      }

      const first = focusable[0];
      const last = focusable[focusable.length - 1];

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last?.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first?.focus();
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
    setFeedbackKey((count) => count + 1);
  }

  function confirmSwitch(): void {
    replaceWith(target, item);
    setSwitchOpen(false);
    setLineLimit(false);
    setAnnouncement(t("added", { name: dish.name }));
    setFeedbackKey((count) => count + 1);
  }

  if (!hydrated) {
    return (
      <span className="inline-flex min-h-11 items-center text-xs text-muted-foreground">
        {t("loading")}
      </span>
    );
  }

  return (
    <div className="relative flex min-w-0 flex-col items-end gap-2">
      {feedbackKey === 0 ? null : (
        <span
          key={feedbackKey}
          aria-hidden="true"
          data-testid="cart-added-feedback"
          className="motion-added pointer-events-none absolute right-full top-0 z-20 mr-2 inline-flex items-center gap-1.5 whitespace-nowrap border border-primary bg-primary px-2.5 py-1 text-xs font-bold text-primary-foreground"
        >
          <Check size={13} aria-hidden="true" />
          {t("added_feedback")}
        </span>
      )}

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
        <QuantityStepper
          name={dish.name}
          quantity={line.quantity}
          onDecrease={() => setQuantity(dish.id, line.quantity - 1)}
          onIncrease={() =>
            setQuantity(
              dish.id,
              Math.min(CART_MAX_QUANTITY, line.quantity + 1),
            )
          }
          decreaseDisabled={line.quantity <= 1}
          increaseDisabled={line.quantity >= CART_MAX_QUANTITY}
        />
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
          ref={dialogRef}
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
