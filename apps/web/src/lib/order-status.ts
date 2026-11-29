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

/**
 * Statuts terminaux négatifs d'une tentative de paiement (ticket #83).
 *
 * Une seule liste partagée par le retour FedaPay et la reprise du checkout :
 * un refus, une annulation ou une expiration ouvrent la relance.
 */
export const FAILED_PAYMENT_STATUSES = [
  "declined",
  "cancelled",
  "expired",
] as const;

export function isFailedPaymentStatus(
  status: string | null | undefined,
): boolean {
  return FAILED_PAYMENT_STATUSES.includes(
    status as (typeof FAILED_PAYMENT_STATUSES)[number],
  );
}

/**
 * Libellé du statut de commande visible par le client (ticket #83).
 *
 * Une commande en ligne non payée reste `pending` en base pour ne pas
 * inventer un statut, mais le restaurant ne l'a pas encore reçue. Le badge
 * doit donc dire qu'elle attend le paiement, jamais le restaurant.
 */
export function orderStatusLabelKey(
  order: Pick<Order, "status" | "payment_method" | "payment_status" | "paid_at">,
): string {
  if (
    order.status === "pending" &&
    order.payment_method === "mobile_money" &&
    !isOrderPaid(order)
  ) {
    return "status_pending_payment";
  }

  return `status_${order.status}`;
}
