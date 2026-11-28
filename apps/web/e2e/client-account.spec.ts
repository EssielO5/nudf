import { expect, test } from "@playwright/test";
import type { Page } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL, WEB_URL } from "./config";

/**
 * Compte client, historique et déconnexion (ticket #74).
 *
 * Le scénario crée un compte avec email et téléphone, lie une commande à la
 * session, la retrouve dans l'historique puis se reconnecte par téléphone. Un
 * second client ne voit ni la liste ni le détail de la première commande.
 * La commande invitée reste couverte par `order-lifecycle.spec.ts`.
 */

const PASSWORD = "un-mot-de-passe-client-e2e";
const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
const clientEmails: string[] = [];

interface Fixture {
  restaurant_id: number;
  email: string;
  slug: string;
  dish_id: number;
  dish_name: string;
}

let fixture: Fixture;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  const email = `e2e-client-resto-${token}@example.test`;
  const slug = `e2e-client-resto-${token}`;

  const output = runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'E2E Client Resto', 'email' => ${JSON.stringify(email)}, 'phone' => '+22990000741', 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => 'Client E2E', 'slug' => ${JSON.stringify(slug)}, 'description' => 'Restaurant du compte client E2E.', 'phone' => '+22990000741', 'email' => ${JSON.stringify(email)}, 'address' => '5 rue du Compte', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 0, 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$category = App\\Models\\Category::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Plats Client E2E', 'display_order' => 1]); ` +
      `$dish = App\\Models\\Dish::factory()->create(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'name' => 'Ablo Client E2E', 'price' => 250000, 'ingredients' => [], 'allergens' => [], 'is_available' => true]); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'email' => $user->email, 'slug' => $restaurant->slug, 'dish_id' => $dish->id, 'dish_name' => $dish->name]);`,
  );

  fixture = JSON.parse(output) as Fixture;
});

test.afterAll(() => {
  if (fixture === undefined) {
    return;
  }

  const emails = JSON.stringify([fixture.email, ...clientEmails]);

  runApiTinker(
    `DB::table('orders')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('analytics_events')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('restaurant_daily_stats')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `App\\Models\\Restaurant::withTrashed()->find(${fixture.restaurant_id})?->forceDelete(); ` +
      `App\\Models\\User::whereIn('email', ${emails})->delete();`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

function uniqueEmail(prefix: string): string {
  const email = `e2e-client-${prefix}-${token}-${Math.random().toString(16).slice(2, 6)}@example.test`;
  clientEmails.push(email);

  return email;
}

function uniquePhone(): string {
  return `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;
}

async function registerClient(
  page: Page,
  email: string | null,
  phone: string | null,
): Promise<void> {
  await page.goto("/fr/compte/inscription");
  await page.getByLabel("Votre nom").fill("Awa Client E2E");

  if (email !== null) {
    await page.getByLabel("Adresse e-mail (facultatif)").fill(email);
  }

  if (phone !== null) {
    await page.getByLabel("Téléphone (facultatif)").fill(phone);
  }

  await page.getByLabel("Mot de passe", { exact: true }).fill(PASSWORD);
  await page.getByLabel("Confirmer le mot de passe").fill(PASSWORD);

  const [response] = await Promise.all([
    page.waitForResponse(
      (candidate) =>
        candidate.url().includes("/api/v1/auth/register") &&
        candidate.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Créer mon compte" }).click(),
  ]);

  expect(response.status()).toBe(201);
  await expect(page).toHaveURL(/\/fr\/compte$/);
  await expect(page.getByRole("heading", { name: "Mon compte" })).toBeVisible();

  const accountResponse = await page.goto("/fr/compte");
  expect(accountResponse?.status()).toBe(200);
  expect(accountResponse?.headers()["cache-control"] ?? "").toContain(
    "no-store",
  );
  expect(accountResponse?.headers()["x-robots-tag"] ?? "").toContain(
    "noindex",
  );
}

async function createClientOrder(
  page: Page,
  customerName: string,
  phone: string,
): Promise<string> {
  return page.evaluate(
    async ({ apiUrl, restaurantId, dishId, name, customerPhone }) => {
      const csrfResponse = await fetch(`${apiUrl}/sanctum/csrf-cookie`, {
        credentials: "include",
        headers: { Accept: "application/json" },
      });

      if (!csrfResponse.ok) {
        throw new Error(`CSRF ${csrfResponse.status}`);
      }

      const cookie = document.cookie
        .split("; ")
        .find((part) => part.startsWith("XSRF-TOKEN="));
      const tokenValue =
        cookie === undefined
          ? ""
          : decodeURIComponent(cookie.slice("XSRF-TOKEN=".length));

      const response = await fetch(`${apiUrl}/api/v1/client/orders`, {
        method: "POST",
        credentials: "include",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-XSRF-TOKEN": tokenValue,
        },
        body: JSON.stringify({
          restaurant_id: restaurantId,
          fulfillment_type: "pickup",
          customer_name: name,
          customer_phone: customerPhone,
          delivery_address: null,
          delivery_notes: null,
          payment_method: "cash",
          idempotency_key: `e2e-client-${Date.now()}-${Math.random().toString(16).slice(2)}`,
          items: [{ dish_id: dishId, quantity: 1 }],
        }),
      });
      const body = (await response.json()) as {
        order?: { reference?: string };
        error?: { code?: string };
      };

      if (response.status !== 201 || body.order?.reference === undefined) {
        throw new Error(`Commande ${response.status} ${JSON.stringify(body)}`);
      }

      return body.order.reference;
    },
    {
      apiUrl: API_URL,
      restaurantId: fixture.restaurant_id,
      dishId: fixture.dish_id,
      name: customerName,
      customerPhone: phone,
    },
  );
}

test("inscription, commande liée, historique, détail et reconnexion par téléphone", async ({
  page,
}) => {
  const email = uniqueEmail("principal");
  const phone = uniquePhone();

  await registerClient(page, email, phone);
  await expect(page.getByText("Aucune commande pour le moment.")).toBeVisible();

  const reference = await createClientOrder(page, "Awa Client E2E", phone);

  await page.goto("/fr/compte");
  const row = page
    .getByTestId("client-order-row")
    .filter({ hasText: reference });

  await expect(row).toContainText("En attente du restaurant");
  await expect(row).toContainText("2 500 FCFA");

  await row.getByRole("link", { name: "Voir la commande" }).click();
  await expect(page).toHaveURL(
    new RegExp(`/fr/compte/commandes/${reference}$`),
  );
  await expect(page.getByTestId("order-reference")).toHaveText(reference);
  await expect(page.getByText(fixture.dish_name)).toBeVisible();
  await expect(page.getByText("En attente du restaurant").first()).toBeVisible();

  const [cancelResponse] = await Promise.all([
    page.waitForResponse((candidate) =>
      candidate.url().includes(`/api/v1/client/orders/${reference}/cancel`),
    ),
    page.getByRole("button", { name: "Annuler ma commande" }).click(),
  ]);
  expect(cancelResponse.status(), await cancelResponse.text()).toBe(200);
  await expect(page.getByText("Votre commande est annulée.")).toBeVisible();
  await expect(page.getByText("Annulée").first()).toBeVisible();

  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await expect(page).toHaveURL(/\/fr\/auth\/login$/);

  await page.goto("/fr/compte");
  await expect(page).toHaveURL(/\/fr\/auth\/login$/);

  await page.getByLabel("Email ou téléphone").fill(phone);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page).toHaveURL(/\/fr\/compte$/);
  await expect(
    page.getByTestId("client-order-row").filter({ hasText: reference }),
  ).toBeVisible();
});

test("une commande passée depuis le checkout est liée au compte", async ({
  page,
}) => {
  await registerClient(page, uniqueEmail("checkout"), uniquePhone());

  await page.goto(`/fr/restaurants/${fixture.slug}`);
  await page
    .getByRole("button", { name: `Ajouter ${fixture.dish_name} au panier` })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  await expect(page).toHaveURL(/\/fr\/panier\/commande$/);
  await expect(page.getByText(/Cette commande sera ajoutée à l'historique/)).toBeVisible();

  const [response] = await Promise.all([
    page.waitForResponse(
      (candidate) =>
        candidate.url().includes("/api/v1/client/orders") &&
        candidate.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Confirmer la commande" }).click(),
  ]);

  expect(response.status()).toBe(201);
  await expect(page).toHaveURL(/\/fr\/commandes\/NUD-/);
  await expect(page.getByTestId("order-reference")).toContainText("NUD-");

  await page.getByRole("link", { name: "Voir dans mon compte" }).click();
  await expect(page).toHaveURL(/\/fr\/compte\/commandes\/NUD-/);
  await expect(page.getByTestId("order-reference")).toContainText("NUD-");
});

test("une écriture client sans jeton CSRF est refusée", async ({ page }) => {
  await registerClient(page, uniqueEmail("csrf"), uniquePhone());

  const response = await page.request.put(
    `${API_URL}/api/v1/client/profile`,
    {
      data: { name: "Sans jeton" },
      headers: { Accept: "application/json", Origin: WEB_URL },
    },
  );

  expect(response.status()).toBe(419);
});

test("un autre client ne voit ni l'historique ni le détail", async ({
  page,
}) => {
  const firstEmail = uniqueEmail("premier");
  const firstPhone = uniquePhone();
  await registerClient(page, firstEmail, firstPhone);
  const reference = await createClientOrder(page, "Awa Premier", firstPhone);

  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await expect(page).toHaveURL(/\/fr\/auth\/login$/);

  await registerClient(page, uniqueEmail("second"), uniquePhone());
  await expect(page.getByText("Aucune commande pour le moment.")).toBeVisible();
  await expect(
    page.getByTestId("client-order-row").filter({ hasText: reference }),
  ).toHaveCount(0);

  const response = await page.goto(`/fr/compte/commandes/${reference}`);
  expect(response?.status()).toBe(404);
  await expect(
    page.getByRole("heading", {
      name: "Oups, cette page n'est pas à la carte.",
    }),
  ).toBeVisible();
});

test("les préférences client se pilotent au clavier, en mobile et avec le mot de passe actuel", async ({
  page,
}) => {
  await registerClient(page, uniqueEmail("profil"), uniquePhone());

  await page.getByLabel("Votre nom").focus();
  await expect(page.getByLabel("Votre nom")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Adresse e-mail (facultatif)")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Téléphone (facultatif)")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Langue")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Mot de passe actuel")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(
    page.getByRole("button", { name: "Enregistrer mes préférences" }),
  ).toBeFocused();

  await page.getByLabel("Votre nom").fill("Awa Profil E2E");
  await page.getByRole("button", { name: "Enregistrer mes préférences" }).click();
  await expect(page.getByTestId("account-saved")).toBeVisible();

  await page
    .getByLabel("Adresse e-mail (facultatif)")
    .fill(uniqueEmail("profil-nouveau"));
  await page.getByRole("button", { name: "Enregistrer mes préférences" }).click();
  await expect(
    page.locator("#account-current-password-error"),
  ).toBeVisible();

  await page.getByLabel("Mot de passe actuel").fill(PASSWORD);
  await page.getByRole("button", { name: "Enregistrer mes préférences" }).click();
  await expect(page.getByTestId("account-saved")).toBeVisible();

  await page.setViewportSize({ width: 360, height: 800 });
  await page.goto("/fr/compte");
  const overflow = await page.evaluate(
    () =>
      document.documentElement.scrollWidth -
      document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(0);
});

test("l'inscription client se pilote au clavier et reste utilisable en mobile 360", async ({
  page,
}) => {
  await page.goto("/fr/compte/inscription");

  await page.getByLabel("Votre nom").focus();
  await expect(page.getByLabel("Votre nom")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Adresse e-mail (facultatif)")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Téléphone (facultatif)")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Mot de passe", { exact: true })).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Confirmer le mot de passe")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(
    page.getByRole("button", { name: "Créer mon compte" }),
  ).toBeFocused();

  await page.setViewportSize({ width: 360, height: 800 });
  await page.goto("/fr/compte/inscription");

  const overflow = await page.evaluate(
    () =>
      document.documentElement.scrollWidth -
      document.documentElement.clientWidth,
  );
  expect(overflow).toBeLessThanOrEqual(0);

  const submit = page.getByRole("button", { name: "Créer mon compte" });
  const box = await submit.boundingBox();
  expect(box?.height ?? 0).toBeGreaterThanOrEqual(44);
});
