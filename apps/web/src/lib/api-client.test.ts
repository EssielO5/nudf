import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { afterEach, describe, expect, it, vi } from "vitest";
import {
  ApiClientError,
  apiGet,
  isValidationErrorFor,
  visitorIpFromHeaders,
} from "./api-client";

const nextHeaders = vi.hoisted(() => ({ current: new Headers() }));

vi.mock("next/headers", () => ({
  headers: async () => nextHeaders.current,
}));

function validationError(details: unknown): ApiClientError {
  return new ApiClientError(
    422,
    "VALIDATION_FAILED",
    "Données invalides.",
    details,
  );
}

describe("isValidationErrorFor", () => {
  it("reconnaît le champ d'une erreur de validation", () => {
    expect(
      isValidationErrorFor(validationError({ page: ["Trop grand."] }), "page"),
    ).toBe(true);
  });

  it("refuse un autre champ", () => {
    expect(
      isValidationErrorFor(validationError({ page: ["Trop grand."] }), "city"),
    ).toBe(false);
  });

  it("refuse une erreur qui n'est pas une validation", () => {
    expect(
      isValidationErrorFor(
        new ApiClientError(500, "HTTP_ERROR", "Erreur", null),
        "page",
      ),
    ).toBe(false);
  });

  it("refuse des détails absents ou non objets", () => {
    expect(isValidationErrorFor(validationError(null), "page")).toBe(false);
    expect(isValidationErrorFor(validationError("page"), "page")).toBe(false);
    expect(isValidationErrorFor(new Error("boom"), "page")).toBe(false);
  });
});

/**
 * Clé de service SSR (#54).
 *
 * Le client HTTP des pages serveur joint la clé aux lectures ; le bundle
 * navigateur ne la contient pas et n'envoie donc jamais l'en-tête.
 */
function mockFetch(): ReturnType<typeof vi.fn> {
  const fetchMock = vi.fn(
    async () =>
      new Response(JSON.stringify({ data: [] }), {
        status: 200,
        headers: { "Content-Type": "application/json" },
      }),
  );

  vi.stubGlobal("fetch", fetchMock);

  return fetchMock;
}

function requestHeaders(fetchMock: ReturnType<typeof vi.fn>): HeadersInit {
  const init = fetchMock.mock.calls[0]?.[1] as RequestInit | undefined;

  return init?.headers ?? {};
}

afterEach(() => {
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
  nextHeaders.current = new Headers();
});

describe("apiGet et clé de service SSR", () => {
  it("joint la clé sur un appel serveur quand elle est configurée", async () => {
    vi.stubEnv("API_SERVICE_KEY", "cle-de-test-0123456789abcdef01234567");
    const fetchMock = mockFetch();

    await apiGet("/restaurants");

    expect(requestHeaders(fetchMock)).toMatchObject({
      Accept: "application/json",
      "X-NuDF-SSR-Key": "cle-de-test-0123456789abcdef01234567",
    });
  });

  it("n'envoie aucun en-tête de service sans clé configurée", async () => {
    vi.stubEnv("API_SERVICE_KEY", "");
    const fetchMock = mockFetch();

    await apiGet("/restaurants");

    expect(requestHeaders(fetchMock)).toEqual({ Accept: "application/json" });
  });

  it("n'envoie jamais la clé depuis le navigateur", async () => {
    vi.stubEnv("API_SERVICE_KEY", "cle-de-test-0123456789abcdef01234567");
    vi.stubGlobal("window", {});
    const fetchMock = mockFetch();

    await apiGet("/restaurants");

    expect(requestHeaders(fetchMock)).toEqual({ Accept: "application/json" });
  });

  it("normalise les espaces autour de la clé", async () => {
    vi.stubEnv("API_SERVICE_KEY", "  cle-de-test-0123456789abcdef01234567  ");
    const fetchMock = mockFetch();

    await apiGet("/restaurants");

    expect(requestHeaders(fetchMock)).toMatchObject({
      "X-NuDF-SSR-Key": "cle-de-test-0123456789abcdef01234567",
    });
  });

  it("joint l'IP visiteur transmise par le proxy Next", async () => {
    nextHeaders.current = new Headers({
      "x-forwarded-for": "203.0.113.7, 10.0.0.1",
    });
    vi.stubEnv("API_SERVICE_KEY", "cle-de-test-0123456789abcdef01234567");
    const fetchMock = mockFetch();

    await apiGet("/restaurants");

    expect(requestHeaders(fetchMock)).toMatchObject({
      "X-NuDF-SSR-Key": "cle-de-test-0123456789abcdef01234567",
      "X-NuDF-Client-IP": "203.0.113.7",
    });
  });

  it("garde la clé hors des variables publiques Next", () => {
    const source = readFileSync(
      fileURLToPath(new URL("./api-client.ts", import.meta.url)),
      "utf8",
    );

    expect(source).toContain("process.env.API_SERVICE_KEY");
    expect(source).not.toContain("NEXT_PUBLIC_API_SERVICE_KEY");
  });
});

describe("visitorIpFromHeaders", () => {
  it("prend la première IP de X-Forwarded-For", () => {
    expect(
      visitorIpFromHeaders(
        new Headers({ "x-forwarded-for": "203.0.113.7, 10.0.0.1" }),
      ),
    ).toBe("203.0.113.7");
  });

  it("utilise X-Real-IP en repli", () => {
    expect(
      visitorIpFromHeaders(new Headers({ "x-real-ip": "198.51.100.7" })),
    ).toBe("198.51.100.7");
  });

  it("ignore une valeur absente", () => {
    expect(visitorIpFromHeaders(new Headers())).toBeUndefined();
  });
});
