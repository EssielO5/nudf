"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";

/**
 * Erreur du compte client (ticket #74) : message local, jamais de détail
 * interne. Le bouton relance le rendu serveur.
 */
export default function AccountError({
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}): React.JSX.Element {
  const t = useTranslations("Account");

  return (
    <main className="container py-10">
      <h1 className="font-display text-3xl font-extrabold">
        {t("error_title")}
      </h1>
      <p className="mt-2 max-w-prose text-sm text-muted-foreground">
        {t("error_body")}
      </p>
      <div className="mt-6">
        <Button type="button" onClick={reset}>
          {t("retry")}
        </Button>
      </div>
    </main>
  );
}
