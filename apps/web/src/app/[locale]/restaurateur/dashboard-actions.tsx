"use client";

import { useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import { Pencil, RefreshCw, Utensils } from "lucide-react";
import { FreshnessMeter } from "@/components/freshness-badge";
import { Button } from "@/components/ui/button";
import { authErrorMessage } from "@/lib/auth-client";
import { formatVerificationDate } from "@/lib/format";
import { verifyMenu } from "@/lib/menu-client";

interface DashboardActionsProps {
  initialMenuUpdatedAt: string | null;
  initialFreshnessDays: number | null;
}

type Notice = { kind: "success" | "error"; text: string };

/**
 * État du menu et actions rapides du tableau de bord (ticket #64).
 *
 * La vérification utilise la session du restaurateur connecté (route #62),
 * jamais un lien signé : le lien magique reste disponible pour la vérification
 * quotidienne mais n'est plus le point d'entrée obligatoire.
 */
export function DashboardActions({
  initialMenuUpdatedAt,
  initialFreshnessDays,
}: DashboardActionsProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const [menuUpdatedAt, setMenuUpdatedAt] = useState(initialMenuUpdatedAt);
  const [freshnessDays, setFreshnessDays] = useState(initialFreshnessDays);
  const [pending, setPending] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);

  const freshnessLabel =
    freshnessDays === null
      ? t("freshness_none")
      : t("freshness", { days: freshnessDays });

  async function handleVerify(): Promise<void> {
    if (pending) {
      return;
    }

    setPending(true);
    setNotice(null);

    try {
      const result = await verifyMenu();
      setMenuUpdatedAt(result.menu_updated_at);
      setFreshnessDays(result.freshness_days);
      setNotice({ kind: "success", text: t("confirm_success") });
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("confirm_error")),
      });
    } finally {
      setPending(false);
    }
  }

  return (
    <section
      aria-labelledby="dashboard-actions-title"
      aria-busy={pending}
      className="border border-border bg-card p-4 sm:p-5"
    >
      <h2
        id="dashboard-actions-title"
        className="font-display text-2xl font-bold text-foreground"
      >
        {t("dashboard_actions_title")}
      </h2>

      <div className="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
        <div className="min-w-0">
          <FreshnessMeter days={freshnessDays} label={freshnessLabel} />
          <p
            data-testid="dashboard-menu-freshness"
            className="mt-2 text-sm font-bold text-foreground"
          >
            {freshnessLabel}
          </p>
          <p className="mt-1 text-xs text-muted-foreground">
            {menuUpdatedAt === null
              ? t("never_verified")
              : t("last_verified", {
                  date: formatVerificationDate(menuUpdatedAt),
                })}
          </p>
        </div>

        <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap lg:justify-end">
          <Button
            type="button"
            onClick={handleVerify}
            disabled={pending}
            className="min-h-11"
          >
            <RefreshCw size={16} aria-hidden="true" />
            {pending ? t("confirming") : t("dashboard_verify")}
          </Button>
          <Button asChild variant="outline" className="min-h-11">
            <Link href="#profile">
              <Pencil size={16} aria-hidden="true" />
              {t("dashboard_edit_profile")}
            </Link>
          </Button>
          <Button asChild variant="outline" className="min-h-11">
            <Link href="#menu">
              <Utensils size={16} aria-hidden="true" />
              {t("dashboard_manage_menu")}
            </Link>
          </Button>
        </div>
      </div>

      {notice === null ? null : (
        <p
          role={notice.kind === "error" ? "alert" : "status"}
          data-testid="dashboard-action-notice"
          className={[
            "mt-4 border p-3 text-sm leading-relaxed",
            notice.kind === "error"
              ? "border-destructive/40 bg-destructive/10 text-destructive"
              : "border-primary/40 bg-primary/5 text-foreground",
          ].join(" ")}
        >
          {notice.text}
        </p>
      )}
    </section>
  );
}
