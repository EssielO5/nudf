import { getTranslations } from "next-intl/server";

/**
 * Chargement de l'espace restaurateur (ticket #64).
 *
 * Squelette sobre et annoncé aux lecteurs d'écran : aucune valeur n'est
 * affichée avant la réponse de l'API.
 */
export default async function RestaurateurLoading(): Promise<React.JSX.Element> {
  const t = await getTranslations("Restaurateur");

  return (
    <main
      aria-busy="true"
      aria-live="polite"
      className="container max-w-4xl py-8 md:py-14"
    >
      <p className="text-sm font-semibold text-muted-foreground">
        {t("loading")}
      </p>
      <div aria-hidden="true" className="mt-6 flex flex-col gap-4">
        <div className="h-28 animate-pulse border border-border bg-card" />
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <div className="h-24 animate-pulse border border-border bg-card" />
          <div className="h-24 animate-pulse border border-border bg-card" />
          <div className="h-24 animate-pulse border border-border bg-card" />
          <div className="h-24 animate-pulse border border-border bg-card" />
        </div>
        <div className="h-32 animate-pulse border border-border bg-card" />
      </div>
    </main>
  );
}
