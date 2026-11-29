import { describe, expect, it } from "vitest";
import { OrderStatusSchema } from "@nudf/shared-types";
import {
  ORDER_PROGRESS_STEPS,
  isOrderPaid,
  orderProgressFor,
} from "@/lib/order-status";

/**
 * Progression d'une commande affichée au client (ticket #76).
 *
 * Le rail doit refléter les statuts du contrat partagé sans jamais inventer
 * une étape : une commande annulée n'a pas d'étape courante, et une commande
 * terminée garde toutes les étapes précédentes marquées comme faites.
 */
describe("orderProgressFor", () => {
  it("expose les cinq étapes du cycle dans l'ordre", () => {
    expect(ORDER_PROGRESS_STEPS).toEqual([
      "pending",
      "confirmed",
      "preparing",
      "ready",
      "delivered",
    ]);
  });

  it("couvre tous les statuts non annulés du contrat partagé", () => {
    expect([...ORDER_PROGRESS_STEPS]).toEqual(
      OrderStatusSchema.options.filter((status) => status !== "cancelled"),
    );
  });

  it("marque la première étape comme courante pour une commande en attente", () => {
    const progress = orderProgressFor("pending");

    expect(progress.cancelled).toBe(false);
    expect(progress.steps.map((step) => step.state)).toEqual([
      "current",
      "upcoming",
      "upcoming",
      "upcoming",
      "upcoming",
    ]);
  });

  it("marque les étapes passées comme faites", () => {
    const progress = orderProgressFor("preparing");

    expect(progress.steps.map((step) => step.state)).toEqual([
      "done",
      "done",
      "current",
      "upcoming",
      "upcoming",
    ]);
  });

  it("garde la dernière étape courante, jamais suivie d'une étape vide", () => {
    const progress = orderProgressFor("delivered");

    expect(progress.steps.map((step) => step.state)).toEqual([
      "done",
      "done",
      "done",
      "done",
      "current",
    ]);
  });

  it("n'affiche aucune étape courante pour une commande annulée", () => {
    const progress = orderProgressFor("cancelled");

    expect(progress.cancelled).toBe(true);
    expect(progress.steps.every((step) => step.state === "upcoming")).toBe(true);
  });
});

describe("isOrderPaid", () => {
  it("reconnaît paid_at et les statuts de succès historiques", () => {
    expect(
      isOrderPaid({ paid_at: "2026-11-29T10:00:00Z", payment_status: "pending" }),
    ).toBe(true);
    expect(isOrderPaid({ paid_at: null, payment_status: "captured" })).toBe(
      true,
    );
    expect(isOrderPaid({ paid_at: null, payment_status: "pending" })).toBe(
      false,
    );
  });
});
