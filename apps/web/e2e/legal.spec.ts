import { expect, test, type Page } from "@playwright/test";
import { siteUrlFromEnv } from "../src/lib/seo";

/**
 * Pages légales (#52) : quatre documents publics liés depuis le pied de page,
 * avec leurs champs à compléter. Seam le plus haut : navigateur réel.
 * Prérequis : API sur :8000 et `next start` sur :3000.
 */

const SITE_URL = siteUrlFromEnv();

const LEGAL_PAGES = [
  { slug: "mentions-legales", title: "Mentions légales" },
  { slug: "confidentialite", title: "Politique de confidentialité" },
  { slug: "cookies", title: "Cookies" },
  { slug: "conditions-utilisation", title: "Conditions d'utilisation" },
] as const;

function parseRgb(value: string): [number, number, number] | null {
  const match = /rgba?\(([^)]+)\)/.exec(value);
  if (match === null || match[1] === undefined) {
    return null;
  }
  const parts = match[1].split(",").map((part) => Number.parseFloat(part));
  const [red, green, blue] = parts;
  if (red === undefined || green === undefined || blue === undefined) {
    return null;
  }
  return [red, green, blue];
}

function luminance([red, green, blue]: [number, number, number]): number {
  const channel = (value: number): number => {
    const normalized = value / 255;
    return normalized <= 0.03928
      ? normalized / 12.92
      : ((normalized + 0.055) / 1.055) ** 2.4;
  };
  return (
    0.2126 * channel(red) +
    0.7152 * channel(green) +
    0.0722 * channel(blue)
  );
}

function contrastRatio(
  foreground: [number, number, number],
  background: [number, number, number],
): number {
  const first = luminance(foreground);
  const second = luminance(background);
  const lighter = Math.max(first, second);
  const darker = Math.min(first, second);
  return (lighter + 0.05) / (darker + 0.05);
}

/** Couleur du texte et fond réellement composé (remonte les fonds transparents). */
async function colorsOf(
  page: Page,
  selector: string,
): Promise<{ foreground: string; background: string }> {
  return page.locator(selector).first().evaluate((element) => {
    let current: Element | null = element;
    let background = "rgb(255, 255, 255)";
    while (current !== null) {
      const value = getComputedStyle(current).backgroundColor;
      if (
        value !== "" &&
        value !== "transparent" &&
        value !== "rgba(0, 0, 0, 0)"
      ) {
        background = value;
        break;
      }
      current = current.parentElement;
    }

    const style = getComputedStyle(element);
    return {
      foreground: style.color,
      background,
    };
  });
}

async function expectContrast(
  page: Page,
  selector: string,
  minimum: number,
): Promise<void> {
  const colors = await colorsOf(page, selector);
  const foreground = parseRgb(colors.foreground);
  const background = parseRgb(colors.background);

  expect(foreground, selector).not.toBeNull();
  expect(background, selector).not.toBeNull();
  expect(
    contrastRatio(foreground ?? [0, 0, 0], background ?? [255, 255, 255]),
    selector,
  ).toBeGreaterThanOrEqual(minimum);
}

test("les quatre pages sont liées et accessibles depuis le pied de page", async ({
  page,
}) => {
  for (const legal of LEGAL_PAGES) {
    await page.goto("/fr");

    const link = page
      .locator("footer")
      .getByRole("link", { name: legal.title, exact: true });
    await expect(link).toHaveAttribute("href", `/fr/legal/${legal.slug}`);

    await link.click();
    await expect(page).toHaveURL(
      new RegExp(`/fr/legal/${legal.slug}$`),
    );
    await expect(
      page.getByRole("heading", { level: 1, name: legal.title }),
    ).toBeVisible();
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute(
      "href",
      `${SITE_URL}/fr/legal/${legal.slug}`,
    );
  }
});

test("chaque texte affiche la mention non validée et ses champs à compléter", async ({
  page,
}) => {
  for (const legal of LEGAL_PAGES) {
    await page.goto(`/fr/legal/${legal.slug}`);

    const notice = page.getByTestId("legal-draft-notice");
    await expect(notice).toBeVisible();
    await expect(notice).toContainText("non validé juridiquement");

    await expect(
      page.getByTestId("legal-placeholder").first(),
    ).toBeVisible();
    await expect(
      page.getByText("À compléter", { exact: true }).first(),
    ).toBeVisible();
    await expect(page.getByTestId("legal-updated")).toContainText(
      "23 novembre 2026",
    );

    // Négatif : aucune validation ni immatriculation inventée.
    const text = await page.locator("main").innerText();
    expect(text).not.toMatch(/politique validée|textes validés/i);
    expect(text).not.toMatch(/entité immatriculée/i);
    expect(text).not.toMatch(/RCCM\s*[:=]\s*\d/i);
    expect(text).not.toMatch(/IFU\s*[:=]\s*\d/i);
  }
});

test("clavier : les quatre pages offrent des liens focalisables et activables", async ({
  page,
}) => {
  for (const legal of LEGAL_PAGES) {
    await page.goto(`/fr/legal/${legal.slug}`);

    const home = page.getByRole("link", { name: "Retour à l'accueil" });
    await home.focus();
    await expect(home).toBeFocused();

    const footerNav = page.getByRole("navigation", {
      name: "Informations légales",
    });
    const footerLinks = footerNav.getByRole("link");
    await expect(footerLinks).toHaveCount(LEGAL_PAGES.length);
    await footerLinks.first().focus();
    await expect(footerLinks.first()).toBeFocused();

    const otherPages = page.getByRole("navigation", {
      name: "Autres pages légales",
    });
    await expect(otherPages.getByRole("link")).toHaveCount(
      LEGAL_PAGES.length - 1,
    );
    const firstOther = otherPages.getByRole("link").first();
    await firstOther.focus();
    await expect(firstOther).toBeFocused();
  }

  // Activation réelle au clavier depuis le pied de page.
  await page.goto("/fr/legal/cookies");
  const first = page
    .locator("footer")
    .getByRole("link", { name: "Mentions légales", exact: true });
  await first.focus();
  await expect(first).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(page).toHaveURL(/\/fr\/legal\/mentions-legales$/);

  const otherPages = page.getByRole("navigation", {
    name: "Autres pages légales",
  });
  const cookies = otherPages.getByRole("link", {
    name: "Cookies",
    exact: true,
  });
  await cookies.focus();
  await expect(cookies).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(
    otherPages.getByRole("link", {
      name: "Conditions d'utilisation",
      exact: true,
    }),
  ).toBeFocused();
});

test("contraste : titres, texte, champs et pied de page en AA", async ({
  page,
}) => {
  for (const legal of LEGAL_PAGES) {
    await page.goto(`/fr/legal/${legal.slug}`);

    await expectContrast(page, "main h1", 4.5);
    await expectContrast(page, "main p", 4.5);
    await expectContrast(page, '[data-testid="legal-placeholder"]', 4.5);
    await expectContrast(
      page,
      '[data-testid="legal-placeholder"] > p:first-child',
      4.5,
    );
    await expectContrast(page, "footer p", 4.5);
    await expectContrast(page, "footer h2", 4.5);
    await expectContrast(page, "footer nav a", 4.5);
  }
});

test("document inconnu : 404, aucune route admin cachée", async ({ page }) => {
  const response = await page.goto("/fr/legal/admin");

  expect(response?.status()).toBe(404);
  await expect(
    page.getByRole("heading", { level: 1, name: "Mentions légales" }),
  ).toHaveCount(0);
});

test("mobile 360 : aucune page ne déborde, texte lisible, cibles de 44 px", async ({
  page,
}) => {
  await page.setViewportSize({ width: 360, height: 740 });

  for (const legal of LEGAL_PAGES) {
    await page.goto(`/fr/legal/${legal.slug}`);

    const width = await page.evaluate(() => ({
      client: document.documentElement.clientWidth,
      scroll: document.documentElement.scrollWidth,
      body: document.body.scrollWidth,
    }));
    expect(width.scroll, legal.slug).toBeLessThanOrEqual(width.client);
    expect(width.body, legal.slug).toBeLessThanOrEqual(width.client);

    const fontSize = await page
      .locator("main article p.text-base")
      .first()
      .evaluate((element) => Number.parseFloat(getComputedStyle(element).fontSize));
    expect(fontSize, legal.slug).toBeGreaterThanOrEqual(16);

    const smallTargets = await page.evaluate(() => {
      const viewportWidth = document.documentElement.clientWidth;
      return Array.from(
        document.querySelectorAll<HTMLElement>("footer a[href]"),
      )
        .filter((element) => element.offsetParent !== null)
        .map((element) => {
          const rect = element.getBoundingClientRect();
          return {
            label: (element.textContent ?? "").trim().slice(0, 40),
            width: Math.round(rect.width),
            height: Math.round(rect.height),
            left: Math.round(rect.left),
            right: Math.round(rect.right),
          };
        })
        .filter(
          (target) =>
            target.height < 44 ||
            target.width < 44 ||
            target.left < -1 ||
            target.right > viewportWidth + 1,
        );
    });
    expect(smallTargets, legal.slug).toEqual([]);
  }
});
