import { getTranslations } from "next-intl/server";
import { isDemoMode } from "@/lib/public-config";

/**
 * Bandeau du mode démo (ADR-035). Composant serveur : il n'apparaît que si
 * l'API déclare `payment.demo_mode`, et ne charge aucun JavaScript client.
 */
export async function DemoBanner({
  locale,
}: {
  locale: string;
}): Promise<React.JSX.Element | null> {
  if (!(await isDemoMode())) {
    return null;
  }

  const t = await getTranslations({ locale, namespace: "Demo" });

  return (
    <p
      role="status"
      data-testid="demo-banner"
      className="border-b border-accent/50 bg-accent/15 px-4 py-2 text-center text-sm font-semibold text-foreground"
    >
      {t("banner")}
    </p>
  );
}
