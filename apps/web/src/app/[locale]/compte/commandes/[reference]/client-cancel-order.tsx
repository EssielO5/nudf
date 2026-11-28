"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import type { Order } from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { cancelClientOrder } from "@/lib/account-client";
import { authErrorMessage } from "@/lib/auth-client";

/**
 * Annulation d'une commande de compte (ticket #74).
 *
 * Le bouton n'apparaît que sur une commande encore en attente. Le serveur
 * revérifie le statut et le compte : après acceptation, l'annulation est
 * refusée même si l'affichage était périmé.
 */
export function ClientCancelOrder({
  order,
}: {
  order: Order;
}): React.JSX.Element | null {
  const t = useTranslations("Account");
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [cancelled, setCancelled] = useState(false);

  if (order.status !== "pending" && !cancelled) {
    return null;
  }

  async function handleClick(): Promise<void> {
    if (pending) {
      return;
    }

    setPending(true);
    setError(null);

    try {
      await cancelClientOrder(order.reference);
      setCancelled(true);
      router.refresh();
    } catch (caught) {
      setError(authErrorMessage(caught, t("cancel_error")));
    } finally {
      setPending(false);
    }
  }

  return (
    <section className="border border-destructive/40 bg-destructive/5 p-4 text-sm">
      <h2 className="font-display text-lg font-bold">{t("cancel_title")}</h2>
      <p className="mt-1 max-w-prose text-muted-foreground">
        {t("cancel_hint")}
      </p>

      {cancelled ? (
        <p role="status" className="mt-3 font-semibold text-primary">
          {t("cancel_success")}
        </p>
      ) : (
        <Button
          type="button"
          variant="outline"
          size="lg"
          disabled={pending}
          onClick={handleClick}
          className="mt-3"
        >
          {pending ? t("cancel_pending") : t("cancel_submit")}
        </Button>
      )}

      {error === null ? null : (
        <p role="alert" className="mt-2 text-destructive">
          {error}
        </p>
      )}
    </section>
  );
}
