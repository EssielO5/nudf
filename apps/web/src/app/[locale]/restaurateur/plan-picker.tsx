"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { useTranslations } from "next-intl";
import type { PlanSummary } from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { authErrorMessage } from "@/lib/auth-client";
import { formatPriceFcfa } from "@/lib/format";
import { subscribeToPlan } from "@/lib/subscription-client";

interface PlanPickerProps {
  plans: PlanSummary[];
  currentPlanCode: string;
}

type Notice = { kind: "success" | "error"; text: string };

/**
 * Choix d'une offre en mode démo (ADR-035).
 *
 * Affiché seulement quand l'API déclare le mode démo. Le paiement est simulé
 * et validé tout de suite : aucun champ de paiement, aucune donnée carte. Seul
 * le code du plan part au serveur, qui relit le prix.
 */
export function PlanPicker({
  plans,
  currentPlanCode,
}: PlanPickerProps): React.JSX.Element {
  const t = useTranslations("Demo");
  const router = useRouter();
  const [currentCode, setCurrentCode] = useState(currentPlanCode);
  const [pendingCode, setPendingCode] = useState<string | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);

  async function handleSubscribe(plan: PlanSummary): Promise<void> {
    if (pendingCode !== null) {
      return;
    }

    setPendingCode(plan.code);
    setNotice(null);

    try {
      const result = await subscribeToPlan(plan.code);

      setCurrentCode(result.subscription.plan.code);
      setNotice({
        kind: "success",
        text: t("plans_success", { name: result.subscription.plan.name }),
      });
      router.refresh();
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("plans_error")),
      });
    } finally {
      setPendingCode(null);
    }
  }

  return (
    <section
      aria-labelledby="plan-picker-title"
      aria-busy={pendingCode !== null}
      data-testid="plan-picker"
      className="border border-border bg-card p-4 sm:p-5"
    >
      <h2
        id="plan-picker-title"
        className="font-display text-2xl font-bold text-foreground"
      >
        {t("plans_title")}
      </h2>
      <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
        {t("plans_intro")}
      </p>

      <ul className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {plans.map((plan) => {
          const isCurrent = plan.code === currentCode;
          const price = plan.is_free
            ? t("plans_free")
            : plan.period === "none"
              ? formatPriceFcfa(plan.price)
              : `${formatPriceFcfa(plan.price)} ${t(`plans_period_${plan.period}`)}`;

          return (
            <li
              key={plan.code}
              data-testid={`plan-${plan.code}`}
              className="flex flex-col gap-2 border border-border p-3"
            >
              <p className="font-display text-lg font-bold text-foreground">
                {plan.name}
              </p>
              <p className="text-sm text-muted-foreground">{price}</p>
              {isCurrent ? (
                <p
                  data-testid={`plan-${plan.code}-current`}
                  className="text-sm font-bold text-primary"
                >
                  {t("plans_current")}
                </p>
              ) : plan.is_free ? null : (
                <Button
                  type="button"
                  disabled={pendingCode !== null}
                  onClick={() => void handleSubscribe(plan)}
                >
                  {pendingCode === plan.code
                    ? t("plans_pending")
                    : t("plans_subscribe", { name: plan.name })}
                </Button>
              )}
            </li>
          );
        })}
      </ul>

      {notice !== null ? (
        <p
          role={notice.kind === "error" ? "alert" : "status"}
          className="mt-3 text-sm font-semibold text-foreground"
        >
          {notice.text}
        </p>
      ) : null}
    </section>
  );
}
