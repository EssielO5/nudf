"use client";

import { Minus, Plus } from "lucide-react";
import { useTranslations } from "next-intl";

interface QuantityStepperProps {
  name: string;
  quantity: number;
  onDecrease: () => void;
  onIncrease: () => void;
  decreaseDisabled?: boolean;
  increaseDisabled?: boolean;
}

/**
 * Sélecteur de quantité accessible, partagé par la fiche et le panier
 * (ticket #72). Les boutons font 44 px et le libellé nomme le plat.
 */
export function QuantityStepper({
  name,
  quantity,
  onDecrease,
  onIncrease,
  decreaseDisabled = false,
  increaseDisabled = false,
}: QuantityStepperProps): React.JSX.Element {
  const t = useTranslations("Cart");

  return (
    <div
      className="inline-flex min-h-11 items-center border border-border"
      role="group"
      aria-label={t("quantity_group", { name })}
    >
      <button
        type="button"
        onClick={onDecrease}
        disabled={decreaseDisabled}
        aria-label={t("decrease", { name })}
        className="grid h-11 w-11 place-items-center text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40"
      >
        <Minus size={14} aria-hidden="true" />
      </button>
      <span
        key={quantity}
        className="motion-cart-pop min-w-8 text-center text-sm font-bold tabular-nums"
        aria-live="polite"
      >
        {quantity}
      </span>
      <button
        type="button"
        onClick={onIncrease}
        disabled={increaseDisabled}
        aria-label={t("increase", { name })}
        className="grid h-11 w-11 place-items-center text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40"
      >
        <Plus size={14} aria-hidden="true" />
      </button>
    </div>
  );
}
