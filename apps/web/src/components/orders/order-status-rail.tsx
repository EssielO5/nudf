import { Check } from "lucide-react";
import { useTranslations } from "next-intl";
import type { OrderStatus } from "@nudf/shared-types";
import { orderProgressFor, type OrderStepState } from "@/lib/order-status";

const STATE_LABEL: Record<OrderStepState, string> = {
  done: "progress_done",
  current: "progress_current",
  upcoming: "progress_upcoming",
};

const STATE_MARKER: Record<OrderStepState, string> = {
  done: "border border-primary bg-primary text-primary-foreground",
  current: "motion-status-current border-2 border-primary bg-background text-primary",
  upcoming: "border border-border bg-background text-muted-foreground",
};

/**
 * Rail de progression d'une commande (ticket #76).
 *
 * Le repère courant ne se déplace qu'en transform et ne rejoue qu'au
 * changement de statut, grâce à sa clé. Une commande annulée n'affiche pas de
 * rail : le motif d'annulation porte le sens. L'annonce live d'un changement
 * vit dans la notice du suivi, pour ne pas doubler le texte lu.
 */
export function OrderStatusRail({
  status,
}: {
  status: OrderStatus;
}): React.JSX.Element | null {
  const t = useTranslations("Order");
  const progress = orderProgressFor(status);

  if (progress.cancelled) {
    return null;
  }

  return (
    <section aria-labelledby="order-progress-title" data-testid="order-status-rail">
      <h3 id="order-progress-title" className="sr-only">
        {t("progress_title")}
      </h3>
      <ol className="mt-1 grid grid-cols-5 gap-1.5 sm:gap-3">
        {progress.steps.map((step, index) => {
          const last = index === progress.steps.length - 1;
          const current = step.state === "current";

          return (
            <li
              key={step.status}
              data-step-state={step.state}
              aria-current={current ? "step" : undefined}
              className="min-w-0"
            >
              <span className="flex items-center" aria-hidden="true">
                <span
                  key={current ? status : undefined}
                  data-status={current ? status : undefined}
                  className={`grid h-6 w-6 shrink-0 place-items-center ${STATE_MARKER[step.state]}`}
                >
                  {step.state === "done" ? (
                    <Check size={13} strokeWidth={3} />
                  ) : current ? (
                    <span className="h-2 w-2 bg-primary" />
                  ) : (
                    <span className="h-1.5 w-1.5 bg-border" />
                  )}
                  {current ? (
                    <span aria-hidden="true" className="motion-status-ring" />
                  ) : null}
                </span>
                {last ? null : (
                  <span
                    className={`h-0.5 min-w-0 flex-1 ${
                      step.state === "done" ? "bg-primary" : "bg-border"
                    }`}
                  />
                )}
              </span>
              <span
                className={`mt-2 block break-words pr-1 text-[0.625rem] leading-tight ${
                  current
                    ? "font-bold text-primary"
                    : step.state === "done"
                      ? "font-semibold text-foreground"
                      : "font-medium text-muted-foreground"
                }`}
              >
                {t(`progress_step_${step.status}`)}
                <span className="sr-only">, {t(STATE_LABEL[step.state])}</span>
              </span>
            </li>
          );
        })}
      </ol>
    </section>
  );
}
