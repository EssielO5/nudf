import type { Dish } from "@nudf/shared-types";
import { formatPriceFcfa } from "@/lib/format";
import { cn } from "@/lib/utils";

interface MenuDishListProps {
  dishes: Dish[];
  unavailableLabel: string;
  allergensLabel: string;
}

/**
 * Liste de plats commune aux trois variantes de menu (#50). Tout contenu public
 * est rendu comme du texte par React : aucun `dangerouslySetInnerHTML`, aucune
 * image de plat non contrôlée.
 */
export function MenuDishList({
  dishes,
  unavailableLabel,
  allergensLabel,
}: MenuDishListProps): React.JSX.Element {
  return (
    <ul className="flex flex-col border-t border-border">
      {dishes.map((dish) => {
        const details = [
          dish.is_available ? null : unavailableLabel,
          dish.ingredients.join(", "),
          dish.allergens.length === 0
            ? null
            : `${allergensLabel} : ${dish.allergens.join(", ")}`,
          dish.preparation_time !== null
            ? `${dish.preparation_time} min`
            : null,
        ].filter((detail): detail is string => detail !== null && detail !== "");

        return (
          <li
            key={dish.id}
            className={cn(
              "min-w-0 border-b border-border py-4",
              dish.is_available ? "" : "opacity-60",
            )}
          >
            <div className="flex items-baseline justify-between gap-4">
              <p className="min-w-0 break-words font-display text-lg font-bold leading-tight">
                {dish.name}
              </p>
              <p className="shrink-0 text-sm font-bold">
                {formatPriceFcfa(dish.price)}
              </p>
            </div>
            {dish.description !== null ? (
              <p className="mt-1 max-w-prose break-words text-sm leading-relaxed text-muted-foreground">
                {dish.description}
              </p>
            ) : null}
            {details.length > 0 ? (
              <p className="mt-1 break-words text-xs text-muted-foreground">
                {details.join(" · ")}
              </p>
            ) : null}
          </li>
        );
      })}
    </ul>
  );
}
