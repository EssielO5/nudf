import { useTranslations } from "next-intl";
import { cn } from "@/lib/utils";

interface FreshnessBadgeProps {
  days: number | null;
}

/**
 * Badge « menu vérifié il y a X jours » (ADR-010) : vert si ≤ 7 j,
 * orange si 8–30 j, rien au-delà ou si jamais vérifié (null).
 */
export function FreshnessBadge({
  days,
}: FreshnessBadgeProps): React.JSX.Element | null {
  const t = useTranslations("Restaurants");

  if (days === null || days < 0 || days > 30) {
    return null;
  }

  return (
    <span
      className={cn(
        "inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-1 text-xs",
        days <= 7
          ? "bg-green-100 text-green-900"
          : "bg-amber-100 text-amber-900",
      )}
    >
      {t("freshness", { count: days })}
    </span>
  );
}
