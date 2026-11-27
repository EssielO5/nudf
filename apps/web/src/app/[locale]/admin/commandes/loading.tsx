import { getTranslations } from "next-intl/server";

/**
 * Chargement de la liste ou du détail admin des commandes (ticket #75).
 *
 * Squelette annoncé aux lecteurs d'écran : aucune valeur n'est affichée avant
 * la réponse de l'API.
 */
export default async function AdminOrdersLoading(): Promise<React.JSX.Element> {
  const t = await getTranslations("AdminOrders");

  return (
    <main
      aria-busy="true"
      aria-live="polite"
      className="container flex flex-col gap-6 py-8 md:py-12"
    >
      <p className="text-sm font-semibold text-muted-foreground">
        {t("loading")}
      </p>
      <div aria-hidden="true" className="flex flex-col gap-4">
        <div className="h-10 w-80 max-w-full animate-pulse bg-muted" />
        <div className="h-32 animate-pulse border border-border bg-card" />
        <div className="h-64 animate-pulse border border-border bg-card" />
      </div>
    </main>
  );
}
