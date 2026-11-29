import type { Order, OrderStatus } from "@nudf/shared-types";

/**
 * Progression d'une commande pour le suivi client (ticket #76).
 *
 * Le rail reprend exactement les statuts du contrat partagé. Une commande
 * annulée n'a pas d'étape courante : le motif d'annulation porte le sens, le
 * rail ne prétend pas qu'une étape du cycle est encore en cours.
 */
export const ORDER_PROGRESS_STEPS = [
  "pending",
  "confirmed",
  "preparing",
  "ready",
  "delivered",
] as const;

export type OrderProgressStep = (typeof ORDER_PROGRESS_STEPS)[number];
export type OrderStepState = "done" | "current" | "upcoming";

export interface OrderProgressEntry {
  status: OrderProgressStep;
  state: OrderStepState;
}

export interface OrderProgress {
  steps: OrderProgressEntry[];
  cancelled: boolean;
}

/**
 * Un paiement est réussi si la date `paid_at` existe ou si le statut historique
 * de la commande porte un succès. Point unique pour la confirmation, le suivi
 * et le détail du compte.
 */
export function isOrderPaid(
  order: Pick<Order, "paid_at" | "payment_status">,
): boolean {
  return (
    order.paid_at !== null ||
    ["captured", "approved", "paid"].includes(order.payment_status)
  );
}

export function orderProgressFor(status: OrderStatus): OrderProgress {
  if (status === "cancelled") {
    return {
      steps: ORDER_PROGRESS_STEPS.map((step) => ({
        status: step,
        state: "upcoming",
      })),
      cancelled: true,
    };
  }

  const currentIndex = ORDER_PROGRESS_STEPS.indexOf(status);

  return {
    steps: ORDER_PROGRESS_STEPS.map((step, index) => ({
      status: step,
      state:
        index < currentIndex
          ? "done"
          : index === currentIndex
            ? "current"
            : "upcoming",
    })),
    cancelled: false,
  };
}
