import { Check } from "lucide-react";
import { useTranslations } from "next-intl";
import { useEffect, useRef, useState } from "react";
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
 * rail : le motif d'annulation porte le sens. Le statut est aussi annoncé par
 * une région live pour les lecteurs d'écran.
 */
export function OrderStatusRail({
  status,
}: {
  status: OrderStatus;
}): React.JSX.Element | null {
  const t = useTranslations("Order");
  const progress = orderProgressFor(status);
  const previousStatus = useRef(status);
  const [announcement, setAnnouncement] = useState("");

  // Le statut initial est déjà lisible dans le badge et le rail. La région
  // live ne parle qu'au changement, pour ne pas doubler le texte à l'écran.
  useEffect(() => {
    if (previousStatus.current === status) {
      return;
    }

    previousStatus.current = status;
    setAnnouncement(
      t("status_announcement", { status: t(`status_${status}`) }),
    );
  }, [status, t]);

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

          return (
            <li
              key={step.status}
              data-step-state={step.state}
              aria-current={step.state === "current" ? "step" : undefined}
              className="min-w-0"
            >
              <span className="flex items-center" aria-hidden="true">
                <span
                  key={step.state === "current" ? status : undefined}
                  className={`grid h-6 w-6 shrink-0 place-items-center ${STATE_MARKER[step.state]}`}
                >
                  {step.state === "done" ? (
                    <Check size={13} strokeWidth={3} />
                  ) : step.state === "current" ? (
                    <span className="h-2 w-2 bg-primary" />
                  ) : (
                    <span className="h-1.5 w-1.5 bg-border" />
                  )}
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
                  step.state === "current"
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
      <p
        role="status"
        aria-live="polite"
        data-testid="order-status-announcement"
        className="sr-only"
      >
        {announcement}
      </p>
    </section>
  );
}
