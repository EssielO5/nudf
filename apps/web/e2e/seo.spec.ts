import { expect, test } from "@playwright/test";
import type { APIRequestContext } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { API_URL } from "./config";
import { siteUrlFromEnv } from "../src/lib/seo";

/**
 * Socle SEO public (#46) : robots, sitemap, canonical, Open Graph, JSON-LD
 * honnête et pagination. Seam le plus haut : navigateur réel + API réelle.
 * Prérequis : API sur :8000 et `next start` sur :3000.
 */

/** Même origine et même normalisation que le serveur Next. */
const SITE_URL = siteUrlFromEnv();

/** Pages légales publiques (#52), indexables et datées dans le sitemap. */
const LEGAL_PATHS = [
  "/fr/legal/mentions-legales",
  "/fr/legal/confidentialite",
  "/fr/legal/cookies",
  "/fr/legal/conditions-utilisation",
] as const;

test.beforeEach(() => {
  // Hygiène de quota : le sitemap et les pages appellent l'API depuis le
  // serveur Next, sous le throttle public (300 lectures/min depuis #54).
  clearApiCache();
});

interface ApiRestaurant {
  slug: string;
}

interface ApiListResponse {
  data: ApiRestaurant[];
  meta: { total: number; last_page: number };
}

async function apiList(
  request: APIRequestContext,
  query: string,
): Promise<ApiListResponse> {
  const response = await request.get(
    `${API_URL}/api/v1/restaurants?${query}`,
  );
  expect(response.ok()).toBeTruthy();
  return (await response.json()) as ApiListResponse;
}

/** Vérifie une URL absolue de la liste et ses paramètres. */
function listUrl(
  href: string | null,
  expectedPage: number | null,
  expectedParams: Record<string, string>,
): void {
  expect(href).not.toBeNull();

  const url = new URL(href ?? "");
  expect(url.origin).toBe(SITE_URL);
  expect(url.pathname).toBe("/fr/restaurants");
  expect(url.searchParams.get("page")).toBe(
    expectedPage === null ? null : String(expectedPage),
  );
  for (const [key, value] of Object.entries(expectedParams)) {
    expect(url.searchParams.get(key)).toBe(value);
  }
}

/** Toutes les fiches actives, page par page (l'API plafonne per_page à 100). */
async function allActiveSlugs(
  request: APIRequestContext,
): Promise<string[]> {
  const slugs: string[] = [];

  for (let page = 1; page <= 100; page += 1) {
    const list = await apiList(
      request,
      `per_page=100&sort=name&page=${page}`,
    );
    slugs.push(...list.data.map((restaurant) => restaurant.slug));

    if (page >= list.meta.last_page) {
      return slugs;
    }
  }

  throw new Error("Sitemap : plus de 100 pages d'API à vérifier.");
}

test("robots.txt ouvre le public, laisse /r/ crawlable et ferme admin et API", async ({
  request,
}) => {
  const response = await request.get("/robots.txt");

  expect(response.ok()).toBeTruthy();
  expect(response.headers()["content-type"]).toContain("text/plain");

  const body = await response.text();
  expect(body).toContain("User-Agent: *");
  expect(body).toContain("Allow: /");

  for (const path of ["/admin", "/*/admin", "/api"]) {
    expect(body).toContain(`Disallow: ${path}`);
  }

  // Le lien magique doit rester crawlable pour que son noindex soit lu
  // (ADR-014, décision propriétaire 2026-11-22, option A).
  expect(body).not.toContain("Disallow: /r/");
  expect(body).not.toContain("Disallow: /*/r/");

  expect(body).toContain(`Sitemap: ${SITE_URL}/sitemap.xml`);
});

test("sitemap.xml : accueil, liste et fiches actives, sans privé", async ({
  request,
}) => {
  const list = await apiList(request, "per_page=100&sort=name");
  const sitemap = await request.get("/sitemap.xml");

  expect(sitemap.ok()).toBeTruthy();
  expect(sitemap.headers()["content-type"]).toContain("xml");

  const xml = await sitemap.text();
  expect(xml).toContain(`<loc>${SITE_URL}/fr</loc>`);
  expect(xml).toContain(`<loc>${SITE_URL}/fr/restaurants</loc>`);
  for (const path of LEGAL_PATHS) {
    expect(xml).toContain(`<loc>${SITE_URL}${path}</loc>`);
  }

  expect(list.meta.total).toBeGreaterThan(0);
  for (const slug of await allActiveSlugs(request)) {
    expect(xml).toContain(`<loc>${SITE_URL}/fr/restaurants/${slug}</loc>`);
  }

  // Négatif : aucun lien magique, aucune route privée, aucune page fresh.
  expect(xml).not.toContain("/r/");
  expect(xml).not.toContain("signature");
  expect(xml).not.toContain("expires");
  expect(xml).not.toContain("/admin");
  expect(xml).not.toContain("/api");
  expect(xml).not.toContain("fresh=1");

  for (const match of xml.matchAll(/<loc>([^<]+)<\/loc>/g)) {
    expect(match[1]).not.toContain("?");
  }
});

test("liste : canonical, Open Graph et rel=prev/next par page", async ({
  page,
  request,
}) => {
  const list = await apiList(request, "per_page=5");
  test.skip(list.meta.last_page < 3, "Seed trop petit pour trois pages.");

  await page.goto("/fr/restaurants?per_page=5&page=2&sort=name");

  const canonical = page.locator('link[rel="canonical"]');
  await expect(canonical).toHaveCount(1);
  const canonicalHref = await canonical.getAttribute("href");
  listUrl(canonicalHref, 2, { per_page: "5", sort: "name" });

  await expect(
    page.locator('meta[property="og:url"]'),
  ).toHaveAttribute("content", canonicalHref ?? "");
  await expect(page.locator('meta[property="og:title"]')).toHaveAttribute(
    "content",
    "Restaurants",
  );

  const prev = page.locator('link[rel="prev"]');
  const next = page.locator('link[rel="next"]');
  await expect(prev).toHaveCount(1);
  await expect(next).toHaveCount(1);
  // La page 1 est le canonical de la liste : pas de `page=1` dupliqué.
  listUrl(await prev.getAttribute("href"), null, {
    per_page: "5",
    sort: "name",
  });
  listUrl(await next.getAttribute("href"), 3, {
    per_page: "5",
    sort: "name",
  });

  // Accessibilité : ordre de focus Précédent -> Suivant, page courante
  // annoncée, navigation clavier réelle.
  const prevLink = page.getByRole("link", { name: "Précédent" });
  const nextLink = page.getByRole("link", { name: "Suivant" });
  await expect(page.locator('[aria-current="page"]')).toHaveText(
    `Page 2 sur ${list.meta.last_page}`,
  );
  await prevLink.focus();
  await expect(prevLink).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(nextLink).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(page).toHaveURL(/page=3/);
});

test("liste hors bornes : aucune page vide indexée", async ({ page }) => {
  await page.goto("/fr/restaurants?per_page=5&page=999");

  // La page est vide (0 carte) même si le total global reste 50.
  await expect(page.locator('main a[href*="/restaurants/"]')).toHaveCount(0);
  await expect(page.getByText("Aucun restaurant trouvé")).toBeVisible();
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute(
    "content",
    /noindex/,
  );
});

test("liste page 1 : canonical sans page et absence de rel=prev", async ({
  page,
}) => {
  await page.goto("/fr/restaurants?per_page=5&sort=name");

  const href = await page
    .locator('link[rel="canonical"]')
    .getAttribute("href");
  expect(href).not.toBeNull();

  const url = new URL(href ?? "");
  expect(url.origin).toBe(SITE_URL);
  expect(url.pathname).toBe("/fr/restaurants");
  expect(url.searchParams.get("page")).toBeNull();
  expect(url.searchParams.get("per_page")).toBe("5");
  expect(url.searchParams.get("sort")).toBe("name");

  await expect(page.locator('link[rel="prev"]')).toHaveCount(0);
  await expect(page.locator('link[rel="next"]')).toHaveCount(1);
});

test("liste ?fresh=1 : hors indexation et canonical absolu", async ({
  page,
}) => {
  await page.goto("/fr/restaurants?fresh=1");

  await expect(page.locator('meta[name="robots"]')).toHaveAttribute(
    "content",
    /noindex/,
  );

  const href = await page
    .locator('link[rel="canonical"]')
    .getAttribute("href");
  expect(href).not.toBeNull();

  const url = new URL(href ?? "");
  expect(url.origin).toBe(SITE_URL);
  expect(url.pathname).toBe("/fr/restaurants");
  expect(url.searchParams.get("fresh")).toBe("1");
});

test("accueil : canonical absolu et Open Graph", async ({ page }) => {
  await page.goto("/fr");

  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute(
    "href",
    `${SITE_URL}/fr`,
  );
  await expect(page.locator('meta[property="og:url"]')).toHaveAttribute(
    "content",
    `${SITE_URL}/fr`,
  );
  await expect(page.locator('meta[property="og:site_name"]')).toHaveAttribute(
    "content",
    "Nùdutin",
  );
});

test("fiche : canonical, Open Graph et JSON-LD honnête", async ({ page }) => {
  const slug = "le-palais-beninois";
  await page.goto(`/fr/restaurants/${slug}`);

  const expected = `${SITE_URL}/fr/restaurants/${slug}`;
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute(
    "href",
    expected,
  );
  await expect(page.locator('meta[property="og:url"]')).toHaveAttribute(
    "content",
    expected,
  );

  const script = page.locator('script[type="application/ld+json"]');
  await expect(script).toHaveCount(1);
  const raw = (await script.textContent()) ?? "";

  expect(raw).not.toContain("aggregateRating");
  expect(raw).not.toContain("ratingValue");
  expect(raw).not.toContain("reviewCount");
  expect(raw).not.toContain("/r/");
  expect(raw).not.toContain("signature");
  expect(raw).not.toContain("expires");

  const data = JSON.parse(raw) as Record<string, unknown>;
  expect(data["@context"]).toBe("https://schema.org");
  expect(data["@type"]).toBe("Restaurant");
  expect(data.url).toBe(expected);

  const menu = data.hasMenu as Record<string, unknown>;
  expect(menu["@type"]).toBe("Menu");
  expect(Array.isArray(menu.hasMenuSection)).toBeTruthy();
});

test("lien magique : crawlable mais noindex par en-tête et métadonnée", async ({
  page,
  request,
}) => {
  const response = await request.get("/fr/r/le-palais-beninois");
  expect(response.ok()).toBeTruthy();

  const headers = response.headers();
  expect(headers["x-robots-tag"]).toContain("noindex");
  expect(headers["x-robots-tag"]).toContain("nofollow");
  expect(headers["referrer-policy"]).toBe("no-referrer");
  expect(headers["cache-control"]).toContain("no-store");

  await page.goto("/fr/r/le-palais-beninois");

  await expect(page.locator('meta[name="robots"]')).toHaveAttribute(
    "content",
    /noindex/,
  );
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute(
    "content",
    /nofollow/,
  );
});
