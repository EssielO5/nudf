import { describe, expect, it } from "vitest";
import {
  AdminErrorEventListResponseSchema,
  AdminErrorEventResponseSchema,
} from "@nudf/shared-types";

/**
 * Contrat du journal d'erreurs admin (ticket #58).
 *
 * La liste n'a jamais `request` ni `trace` ; le détail ne les porte que si la
 * révélation a eu lieu. Un serveur qui les enverrait sans révélation casse le
 * contrat : l'écran refuse la réponse plutôt que de l'afficher.
 */

const summary = {
  id: 7,
  level: "error",
  type: "RuntimeException",
  exception: "RuntimeException",
  message: "boom",
  file: "app/Fixture.php",
  line: 12,
  url: "https://api.test/x",
  user_id: null,
  request_id: "req-1",
  fingerprint: "a".repeat(64),
  occurred_at: "2026-12-03T10:00:00.000000Z",
  has_request: true,
  has_trace: true,
};

const meta = {
  current_page: 1,
  total: 1,
  per_page: 20,
  last_page: 1,
  prev: null,
  next: null,
};

describe("contrat du journal d'erreurs admin", () => {
  it("accepte une liste sans contexte ni trace", () => {
    const parsed = AdminErrorEventListResponseSchema.parse({
      data: [summary],
      meta,
    });

    expect(parsed.data[0]).not.toHaveProperty("request");
    expect(parsed.data[0]).not.toHaveProperty("trace");
  });

  it("retire request et trace d'une liste qui les enverrait", () => {
    const parsed = AdminErrorEventListResponseSchema.parse({
      data: [{ ...summary, request: { a: 1 }, trace: "#0 leak" }],
      meta,
    });

    expect(parsed.data[0]).not.toHaveProperty("request");
    expect(parsed.data[0]).not.toHaveProperty("trace");
  });

  it("accepte un détail masqué", () => {
    const parsed = AdminErrorEventResponseSchema.parse({
      error_event: { ...summary, revealed: false, request: null, trace: null },
    });

    expect(parsed.error_event.revealed).toBe(false);
  });

  it("refuse un détail non révélé qui porte request ou trace", () => {
    expect(() =>
      AdminErrorEventResponseSchema.parse({
        error_event: {
          ...summary,
          revealed: false,
          request: { body: { x: 1 } },
          trace: null,
        },
      }),
    ).toThrow();
    expect(() =>
      AdminErrorEventResponseSchema.parse({
        error_event: {
          ...summary,
          revealed: false,
          request: null,
          trace: "#0 leak",
        },
      }),
    ).toThrow();
  });

  it("accepte un détail révélé", () => {
    const parsed = AdminErrorEventResponseSchema.parse({
      error_event: {
        ...summary,
        revealed: true,
        request: { method: "POST" },
        trace: "#0 app/Fixture.php(12)",
      },
    });

    expect(parsed.error_event.trace).toBe("#0 app/Fixture.php(12)");
  });

  it("refuse un niveau inconnu", () => {
    expect(() =>
      AdminErrorEventListResponseSchema.parse({
        data: [{ ...summary, level: "fatal" }],
        meta,
      }),
    ).toThrow();
  });
});
