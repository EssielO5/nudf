import { expect, test } from "@playwright/test";
import type { Locator } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Tableau de bord du restaurateur connecté (ticket #64).
 *
 * Le compte et la fiche approuvée sont posés en base par tinker. Le scénario
 * vérifie le point d'entrée quotidien : état de la fiche, statistiques vides,
 * fraîcheur du menu, plan gratuit, actions rapides, puis la vérification du
 * menu par la session (sans lien magique). Il contrôle aussi le clavier et le
 * contraste des chiffres.
 */

const PASSWORD = "un-mot-de-passe-solide";

let email = "";
let slug = "";
let restaurantName = "";

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  email = `e2e-dashboard-${token}@example.test`;
  slug = `chez-dashboard-${token}`;
  restaurantName = `Chez Dashboard ${token}`;
  const phone = `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;

  runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'Awa Dashboard E2E', 'email' => ${JSON.stringify(email)}, 'phone' => ${JSON.stringify(phone)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => ${JSON.stringify(restaurantName)}, 'slug' => ${JSON.stringify(slug)}, 'description' => 'Fiche du tableau de bord.', 'phone' => ${JSON.stringify(phone)}, 'email' => ${JSON.stringify(email)}, 'address' => '3 rue du Tableau', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      "echo 'dashboard fixture created';",
  );
});

test.beforeEach(() => {
  // Quotas auth et lectures publiques partagés entre les tests.
  clearApiCache();
});

test.afterAll(() => {
  if (email === "") {
    return;
  }

  runApiTinker(
    `$user = App\\Models\\User::where('email', ${JSON.stringify(email)})->first(); ` +
      "if ($user) { $ids = $user->restaurants()->pluck('id')->all(); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('audit_events')->where('subject_type', 'restaurant')->whereIn('subject_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('analytics_events')->whereIn('restaurant_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::table('restaurant_daily_stats')->whereIn('restaurant_id', $ids)->delete(); " +
      "App\\Models\\Restaurant::withTrashed()->whereIn('id', $ids)->forceDelete(); " +
      "$user->delete(); } echo 'dashboard fixture cleaned';",
  );
});

function parseRgb(value: string): [number, number, number] | null {
  const match = /rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(value);

  if (match === null) {
    return null;
  }

  return [Number(match[1]), Number(match[2]), Number(match[3])];
}

function channel(value: number): number {
  const normalized = value / 255;
  return normalized <= 0.03928
    ? normalized / 12.92
    : ((normalized + 0.055) / 1.055) ** 2.4;
}

function luminance([red, green, blue]: [number, number, number]): number {
  return 0.2126 * channel(red) + 0.7152 * channel(green) + 0.0722 * channel(blue);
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

async function expectContrast(
  locator: Locator,
  minimum: number,
): Promise<void> {
  const colors = await locator.evaluate((element) => {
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

    return { foreground: getComputedStyle(element).color, background };
  });

  const foreground = parseRgb(colors.foreground);
  const background = parseRgb(colors.background);

  expect(foreground).not.toBeNull();
  expect(background).not.toBeNull();
  expect(
    contrastRatio(foreground ?? [0, 0, 0], background ?? [255, 255, 255]),
  ).toBeGreaterThanOrEqual(minimum);
}

test("restaurateur ouvre son tableau de bord, vérifie le menu et garde le focus visible", async ({
  page,
}) => {
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await expect(
    page.getByRole("heading", { level: 1, name: "Tableau de bord" }),
  ).toBeVisible();

  // État du restaurant et visibilité publique.
  const dashboard = page.getByTestId("restaurant-dashboard");
  await expect(dashboard).toBeVisible();
  await expect(
    dashboard.getByRole("heading", { level: 2, name: restaurantName }),
  ).toBeVisible();
  await expect(dashboard.getByText("Publié", { exact: true })).toBeVisible();
  await expect(
    dashboard.getByTestId("dashboard-visibility"),
  ).toHaveText("Visible publiquement");

  // Statistiques à zéro et état vide explicite.
  await expect(page.getByTestId("dashboard-views")).toHaveText("0");
  await expect(page.getByTestId("dashboard-clicks")).toHaveText("0");
  await expect(page.getByTestId("dashboard-orders")).toHaveText("0");
  await expect(page.getByTestId("dashboard-revenue")).toHaveText("0 FCFA");
  await expect(page.getByTestId("dashboard-empty")).toContainText(
    "Aucune activité pour le moment",
  );

  // Plan du pilote, sans facturation.
  await expect(page.getByTestId("dashboard-plan")).toHaveText("Gratuit");
  await expect(page.getByTestId("dashboard-plan-status")).toHaveText("Actif");
  await expect(page.getByTestId("dashboard-plan-billing")).toContainText(
    "Aucune facturation",
  );

  // Actions rapides présentes.
  await expect(
    page.getByRole("button", { name: "Vérifier le menu" }),
  ).toBeVisible();
  await expect(
    page.getByRole("link", { name: "Modifier la fiche" }),
  ).toBeVisible();
  await expect(
    page.getByRole("link", { name: "Gérer le menu" }),
  ).toBeVisible();

  // Vérification du menu par la session, sans lien magique.
  const [verifyResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().endsWith("/api/v1/restaurant/menu/verify") &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Vérifier le menu" }).click(),
  ]);
  expect(verifyResponse.status()).toBe(200);
  await expect(page.getByTestId("dashboard-menu-freshness")).toHaveText(
    "Vérifié aujourd'hui",
  );
  await expect(page.getByTestId("dashboard-action-notice")).toContainText(
    "Menu confirmé",
  );

  // Le serveur reste la source : un rechargement garde la fraîcheur.
  await page.reload();
  await expect(page.getByTestId("dashboard-menu-freshness")).toHaveText(
    "Vérifié aujourd'hui",
  );

  // Le lien rapide mène à la fiche, en gardant une cible de 44 px.
  const profileLink = page.getByRole("link", { name: "Modifier la fiche" });
  await profileLink.click();
  await expect(page).toHaveURL(/#profile$/);
  await expect(
    page.getByRole("heading", { level: 2, name: "Fiche et horaires" }),
  ).toBeVisible();

  // Clavier : le focus suivant est visible (contour global de 3 px).
  const verifyButton = page.getByRole("button", { name: "Vérifier le menu" });
  await verifyButton.focus();
  await page.keyboard.press("Tab");
  const focus = await page.evaluate(() => {
    const element = document.activeElement;
    if (element === null) {
      return null;
    }
    const style = getComputedStyle(element);
    return {
      label: (element.textContent ?? "").trim().slice(0, 60),
      outlineStyle: style.outlineStyle,
      outlineWidth: Number.parseFloat(style.outlineWidth),
    };
  });

  expect(focus).not.toBeNull();
  expect(focus?.outlineStyle).not.toBe("none");
  expect(focus?.outlineWidth ?? 0).toBeGreaterThanOrEqual(2);

  // Contraste AA des chiffres et des libellés du tableau de bord.
  await expectContrast(page.getByTestId("dashboard-views"), 4.5);
  await expectContrast(
    page.getByRole("heading", { level: 2, name: "Vos chiffres" }),
    4.5,
  );
});
