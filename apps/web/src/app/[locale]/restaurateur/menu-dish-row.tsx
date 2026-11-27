"use client";

import { Check, X } from "lucide-react";
import { useTranslations } from "next-intl";
import type { RestaurantDish } from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { formatPriceFcfa } from "@/lib/format";
import { DishPhotoControl } from "./dish-photo-control";

interface MenuDishRowProps {
  dish: RestaurantDish;
  pending: boolean;
  actionsDisabled: boolean;
  onToggle: (dish: RestaurantDish) => void;
  onEdit: (dish: RestaurantDish) => void;
  onDelete: (dish: RestaurantDish) => void;
  onPhotoUpdated: (dish: RestaurantDish) => void;
}

/**
 * Ligne de plat de l'éditeur de menu (ticket #62).
 *
 * Partagée par les catégories et le bucket « Autres plats » : un plat garde
 * les mêmes actions et le même état, quel que soit son rattachement.
 */
export function MenuDishRow({
  dish,
  pending,
  actionsDisabled,
  onToggle,
  onEdit,
  onDelete,
  onPhotoUpdated,
}: MenuDishRowProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const stateLabel = pending
    ? t("toggling")
    : dish.is_available
      ? t("available")
      : t("unavailable");

  return (
    <li className="flex flex-wrap items-start justify-between gap-3 border-b border-border py-3">
      <div className="flex min-w-0 flex-1 items-start gap-3">
        <DishPhotoControl
          dish={dish}
          disabled={actionsDisabled || pending}
          onUpdated={onPhotoUpdated}
        />
        <div className="min-w-0 flex-1">
          <p className="break-words font-display text-base font-bold leading-tight">
            {dish.name}
          </p>
          {dish.description === null ? null : (
            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
              {dish.description}
            </p>
          )}
          <p className="mt-1 text-sm font-bold">{formatPriceFcfa(dish.price)}</p>
          {dish.allergens.length === 0 ? null : (
            <p className="mt-1 text-xs text-muted-foreground">
              {t("menu_allergens_label")} : {dish.allergens.join(", ")}
            </p>
          )}
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-1">
        <button
          type="button"
          role="switch"
          aria-checked={dish.is_available}
          aria-busy={pending}
          aria-label={`${dish.name} : ${stateLabel}`}
          disabled={pending}
          onClick={() => onToggle(dish)}
          className={[
            "inline-flex min-h-11 min-w-[9rem] items-center justify-center gap-2 border px-3 text-sm font-bold transition-colors",
            dish.is_available
              ? "border-primary bg-primary text-primary-foreground"
              : "border-border bg-muted text-muted-foreground",
            pending ? "cursor-wait opacity-70" : "",
          ].join(" ")}
        >
          {dish.is_available ? (
            <Check size={16} aria-hidden="true" />
          ) : (
            <X size={16} aria-hidden="true" />
          )}
          <span>{stateLabel}</span>
        </button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          aria-label={`${t("menu_edit_dish")} ${dish.name}`}
          disabled={actionsDisabled}
          onClick={() => onEdit(dish)}
        >
          {t("menu_edit_dish")}
        </Button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          aria-label={`${t("menu_delete_dish")} ${dish.name}`}
          disabled={actionsDisabled || pending}
          onClick={() => onDelete(dish)}
        >
          {t("menu_delete_dish")}
        </Button>
      </div>
    </li>
  );
}
