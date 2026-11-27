"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";

interface AdminOrdersErrorProps {
  reset: () => void;
}

/**
 * Échec réseau ou API du back-office des commandes (ticket #75) : message
 * honnête et nouvelle tentative, jamais de valeur inventée.
 */
export default function AdminOrdersError({
  reset,
}: AdminOrdersErrorProps): React.JSX.Element {
  const t = useTranslations("AdminOrders");

  return (
    <main className="container flex min-h-[50vh] max-w-xl flex-col items-center justify-center gap-4 py-16 text-center">
      <h1 className="font-display text-2xl font-bold">
        {t("load_error_title")}
      </h1>
      <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
        {t("load_error_hint")}
      </p>
      <Button onClick={reset}>{t("retry")}</Button>
    </main>
  );
}
