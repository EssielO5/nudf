import { useTranslations } from "next-intl";
import { cn } from "@/lib/utils";

interface FreshnessBadgeProps {
  days: number | null;
}

/**
 * Badge « menu vérifié il y a X jours » (ADR-010) : palmier si ≤ 7 j,
 * hibiscus si 8-30 j, rien au-delà ou si jamais vérifié (null).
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
        "inline-flex shrink-0 items-center gap-1.5 px-2.5 py-1 text-xs font-bold",
        days <= 7
          ? "bg-primary text-primary-foreground"
          : "border border-secondary/40 bg-secondary/5 text-secondary",
      )}
    >
      <span
        aria-hidden="true"
        className={cn(
          "h-1.5 w-1.5 rounded-full",
          days <= 7 ? "bg-accent" : "bg-secondary",
        )}
      />
      {t("freshness", { count: days })}
    </span>
  );
}

interface FreshnessMeterProps {
  days: number | null;
  label?: string;
}

/**
 * Jauge de fraîcheur (signature MAQUIS) : 3 segments = ≤ 7 j, 8-30 j, +30 j.
 * Elle rend l'âge du menu lisible sans dépendre uniquement de la couleur.
 */
export function FreshnessMeter({
  days,
  label,
}: FreshnessMeterProps): React.JSX.Element {
  const t = useTranslations("Restaurants");
  const level =
    days === null ? 0 : days <= 7 ? 3 : days <= 30 ? 2 : 1;
  const resolvedLabel =
    label ??
    (days === null ? t("freshness_none") : t("freshness", { count: days }));

  return (
    <div
      data-testid="freshness-meter"
      role="img"
      aria-label={resolvedLabel}
      className="grid grid-cols-3 gap-1"
    >
      {[0, 1, 2].map((index) => {
        const active = index < level;
        const warn = level === 2 && index === 1;
        return (
          <span
            key={index}
            aria-hidden="true"
            className={cn(
              "h-1 rounded-full",
              active
                ? warn
                  ? "bg-secondary"
                  : "bg-primary"
                : "bg-border",
            )}
          />
        );
      })}
    </div>
  );
}
