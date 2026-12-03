import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import type { AdminErrorEvent } from "@nudf/shared-types";
import { ErrorEventFields } from "@/components/admin/error-event-fields";

/**
 * Sécurité du rendu du journal d'erreurs (#58) : message, url, contexte et
 * trace sont pilotables par un attaquant. Ils sont rendus comme du texte par
 * React ; ce test verrouille l'échappement et l'absence de
 * `dangerouslySetInnerHTML` dans le chemin d'affichage.
 */
const XSS = '<script>window.__xss=1</script><img src=x onerror="window.__xss=2">';

const labels = {
  message: "Message",
  url: "URL",
  request: "Contexte de requête",
  trace: "Trace",
  masked: "Masqué",
  none: "Aucun",
};

const event = (overrides: Partial<AdminErrorEvent>): AdminErrorEvent => ({
  id: 1,
  level: "error",
  type: "RuntimeException",
  exception: "RuntimeException",
  message: XSS,
  file: "app/Fixture.php",
  line: 3,
  url: `https://x.test/?q=${XSS}`,
  user_id: null,
  request_id: null,
  fingerprint: "f".repeat(64),
  occurred_at: "2026-12-03T10:00:00.000000Z",
  has_request: true,
  has_trace: true,
  revealed: true,
  request: { body: { v: XSS } },
  trace: `#0 ${XSS}`,
  ...overrides,
});

describe("ErrorEventFields", () => {
  it("rend message, url, contexte et trace comme du texte échappé", () => {
    const html = renderToStaticMarkup(
      createElement(ErrorEventFields, { event: event({}), labels }),
    );

    expect(html).toContain("&lt;script&gt;window.__xss=1&lt;/script&gt;");
    expect(html).not.toContain("<script");
    expect(html).not.toContain("<img");
    expect(html).not.toContain("onerror=\"");
  });

  it("ne rend ni contexte ni trace tant que la révélation n'a pas eu lieu", () => {
    const html = renderToStaticMarkup(
      createElement(ErrorEventFields, {
        event: event({ revealed: false, request: null, trace: null }),
        labels,
      }),
    );

    expect(html).not.toContain("<pre");
    expect(html).toContain("Masqué");
  });
});
