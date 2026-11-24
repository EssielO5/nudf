import { expect, test } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { API_URL } from "./config";

/**
 * Budgets publics et politique de cache (#54).
 *
 * Les quotas sont comptés par PHPUnit (300 lectures, 60 écritures, 10 auth,
 * clé de service). Ici, la sonde vérifie ce que le client réel observe : les
 * en-têtes de quota annoncés et les réponses publiques qui ne doivent jamais
 * entrer dans un cache partagé. Aucun test n'épuise un quota : la suite
 * partage l'IP du serveur Next et d'autres specs tournent en parallèle.
 */
test.beforeEach(() => {
  clearApiCache();
});

test("les lectures publiques annoncent 300 req/min et un cache public", async ({
  request,
}) => {
  const list = await request.get(
    `${API_URL}/api/v1/restaurants?per_page=1`,
  );

  expect(list.status()).toBe(200);
  expect(list.headers()["x-ratelimit-limit"]).toBe("300");
  expect(list.headers()["cache-control"]).toBe("max-age=60, public");

  const menu = await request.get(
    `${API_URL}/api/v1/restaurants/le-palais-beninois/menu`,
  );

  expect(menu.status()).toBe(200);
  expect(menu.headers()["cache-control"]).toBe("max-age=60, public");
});

test("la fiche et les écritures restent hors cache public", async ({
  request,
}) => {
  const detail = await request.get(
    `${API_URL}/api/v1/restaurants/le-palais-beninois`,
  );

  expect(detail.status()).toBe(200);
  expect(detail.headers()["x-ratelimit-limit"]).toBe("300");
  expect(detail.headers()["cache-control"]).toBe("no-store, private");

  const click = await request.post(
    `${API_URL}/api/v1/restaurants/le-palais-beninois/click`,
    { data: { target: "phone" } },
  );

  expect(click.status()).toBe(200);
  expect(click.headers()["x-ratelimit-limit"]).toBe("60");
  expect(click.headers()["cache-control"]).toBe("no-store, private");
});
