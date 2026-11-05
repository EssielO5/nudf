import Link from "next/link";
import { getTranslations } from "next-intl/server";

interface RestaurateurLinkErrorProps {
  locale: string;
}

/**
 * État d'un lien magique expiré ou invalide (#34).
 *
 * Aucune donnée du restaurant n'est affichée : l'API n'a pas validé la
 * signature, donc il n'y a rien de fiable à montrer (US 18).
 */
export async function RestaurateurLinkError({
  locale,
}: RestaurateurLinkErrorProps): Promise<React.JSX.Element> {
  const t = await getTranslations("Restaurateur");

  return (
    <main className="container max-w-xl py-12 sm:py-16">
      <p className="text-[11px] font-bold uppercase tracking-[0.13em] text-secondary">
        {t("eyebrow")}
      </p>
      <h1 className="mt-2 font-display text-3xl font-bold leading-tight">
        {t("invalid_title")}
      </h1>
      <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
        {t("invalid_hint")}
      </p>
      <Link
        href={`/${locale}`}
        className="mt-6 inline-flex min-h-11 items-center border border-border bg-card px-4 text-sm font-bold transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
      >
        {t("back_home")}
      </Link>
    </main>
  );
}
