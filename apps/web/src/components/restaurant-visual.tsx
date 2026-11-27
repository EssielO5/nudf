import Image from "next/image";
import { cn } from "@/lib/utils";
import { restaurantImage } from "@/lib/restaurant-images";

interface RestaurantVisualProps {
  slug: string;
  name: string;
  /** Cuisine utilisée pour réutiliser une photo de démonstration (#49). */
  cuisine?: string | null;
  /** Couverture téléversée par le restaurateur (#63). Prioritaire sur la démo. */
  imageUrl?: string | null;
  size?: "md" | "lg" | "xl";
  className?: string;
  priority?: boolean;
  sizes?: string;
}

/**
 * Photo de restaurant (démo) - remplace le dégradé générique du lot UI.
 * L'image est décorative : le nom du restaurant est toujours dans le texte
 * adjacent, donc `alt=""` évite une répétition pour les lecteurs d'écran.
 */
export function RestaurantVisual({
  slug,
  name,
  cuisine = null,
  imageUrl = null,
  size = "md",
  className,
  priority = false,
  sizes = "(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw",
}: RestaurantVisualProps): React.JSX.Element {
  return (
    <div
      data-testid="restaurant-visual"
      className={cn(
        "relative overflow-hidden bg-primary",
        size === "xl"
          ? "h-72 w-full md:h-96"
          : size === "lg"
            ? "h-64 w-full md:h-80"
            : "aspect-[4/3] w-full",
        className,
      )}
    >
      <Image
        src={imageUrl ?? restaurantImage(slug, cuisine)}
        alt={size === "xl" ? `Photo de ${name}` : ""}
        aria-hidden={size === "xl" ? undefined : true}
        fill
        priority={priority}
        sizes={sizes}
        className="object-cover"
      />
    </div>
  );
}
