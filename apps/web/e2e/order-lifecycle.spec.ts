import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL } from "./config";

/**
 * Cycle de commande restaurant et suivi client (ticket #73).
 *
 * Le restaurant accepte, prépare, marque prête puis terminée. Le client suit
 * avec sa référence et son téléphone et peut annuler avant acceptation. Le
 * dernier scénario vérifie que les textes libres restent du texte dans le
 * back-office (suivi sécurité #72).
 */

const PASSWORD = "un-mot-de-passe-solide";
const CUSTOMER_NAME = "Awa E2E Cycle";
const CUSTOMER_PHONE = "+229 90 00 00 73";

interface Fixture {
  restaurant_id: number;
  email: string;
  dish_id: number;
  dish_name: string;
}

let fixture: Fixture;
let orderCount = 0;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  const email = `e2e-cycle-${token}@example.test`;
  const slug = `e2e-cycle-${token}`;

  const output = runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'E2E Cycle', 'email' => ${JSON.stringify(email)}, 'phone' => '+22990000173', 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => 'Cycle E2E', 'slug' => ${JSON.stringify(slug)}, 'description' => 'Restaurant du cycle E2E.', 'phone' => '+22990000173', 'email' => ${JSON.stringify(email)}, 'address' => '4 rue du Cycle', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 0, 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$category = App\\Models\\Category::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Plats E2E', 'display_order' => 1]); ` +
      `$dish = App\\Models\\Dish::factory()->create(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'name' => 'Attiéké E2E', 'price' => 250000, 'ingredients' => [], 'allergens' => [], 'is_available' => true]); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'email' => $user->email, 'dish_id' => $dish->id, 'dish_name' => $dish->name]);`,
  );

  fixture = JSON.parse(output) as Fixture;
});

test.afterAll(() => {
  if (fixture === undefined) {
    return;
  }

  runApiTinker(
    `DB::table('orders')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('analytics_events')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('restaurant_daily_stats')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `App\\Models\\Restaurant::withTrashed()->find(${fixture.restaurant_id})?->forceDelete(); ` +
      `App\\Models\\User::where('email', ${JSON.stringify(fixture.email)})->delete();`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

async function createGuestOrder(
  request: import("@playwright/test").APIRequestContext,
  customerName = CUSTOMER_NAME,
  notes: string | null = "Sans piment.",
): Promise<string> {
  orderCount++;

  const created = await request.post(`${API_URL}/api/v1/orders`, {
    data: {
      restaurant_id: fixture.restaurant_id,
      fulfillment_type: "pickup",
      customer_name: customerName,
      customer_phone: CUSTOMER_PHONE,
      delivery_address: null,
      delivery_notes: notes,
      payment_method: "cash",
      idempotency_key: `e2e-cycle-${Date.now()}-${orderCount}`,
      items: [{ dish_id: fixture.dish_id, quantity: 1 }],
    },
    headers: { Accept: "application/json" },
  });

  expect(created.status()).toBe(201);

  return (await created.json()).order.reference as string;
}

async function loginAsRestaurant(
  page: import("@playwright/test").Page,
): Promise<void> {
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(fixture.email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);
}

test("commande invitée, acceptation restaurant, suivi client et clôture", async ({
  page,
  request,
}) => {
  const reference = await createGuestOrder(request);

  await loginAsRestaurant(page);
  await page.getByRole("link", { name: "Gérer les commandes" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur\/commandes$/);

  const card = page
    .getByTestId("restaurant-order-card")
    .filter({ hasText: reference });

  await expect(card).toContainText(CUSTOMER_NAME);
  await expect(card).toContainText(fixture.dish_name);
  await expect(card.getByTestId("restaurant-order-status")).toHaveText(
    "En attente du restaurant",
  );

  await card.getByTestId("restaurant-order-accept").click();
  await expect(card.getByTestId("restaurant-order-status")).toHaveText(
    "Acceptée",
  );

  await card.getByTestId("restaurant-order-preparing").click();
  await expect(card.getByTestId("restaurant-order-status")).toHaveText(
    "En préparation",
  );

  await card.getByTestId("restaurant-order-ready").click();
  await expect(card.getByTestId("restaurant-order-status")).toHaveText("Prête");

  await card.getByTestId("restaurant-order-delivered").click();
  await expect(card.getByTestId("restaurant-order-status")).toHaveText(
    "Terminée",
  );

  await page.goto(`/fr/suivi?reference=${encodeURIComponent(reference)}`);
  await page.getByLabel("Téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("button", { name: "Suivre ma commande" }).click();

  await expect(page.getByTestId("order-reference")).toHaveText(reference);
  await expect(page.getByText("Terminée").first()).toBeVisible();
  await expect(
    page
      .getByTestId("order-timeline-entry")
      .filter({ hasText: "Acceptée par le restaurant" }),
  ).toBeVisible();
});

test("le client annule avant acceptation et voit le motif", async ({
  page,
  request,
}) => {
  const reference = await createGuestOrder(request);
  const xssReason = '<img src=x onerror="window.__xss=1">';

  let dialogOpened = false;
  page.on("dialog", async (dialog) => {
    dialogOpened = true;
    await dialog.dismiss();
  });

  await page.goto(`/fr/suivi?reference=${encodeURIComponent(reference)}`);
  await page.getByLabel("Téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("button", { name: "Suivre ma commande" }).click();

  await page.getByLabel("Motif (facultatif)").fill(xssReason);
  await page.getByRole("button", { name: "Annuler ma commande" }).click();

  await expect(page.getByText("Annulée").first()).toBeVisible();
  await expect(page.getByTestId("order-cancellation-reason")).toContainText(
    xssReason,
  );

  const executed = await page.evaluate(
    () => (window as unknown as { __xss?: number }).__xss,
  );

  expect(executed).toBeUndefined();
  expect(dialogOpened).toBe(false);
});

test("les textes du client restent du texte dans le back-office", async ({
  page,
  request,
}) => {
  const xssName = 'E2E Cycle <img src=x onerror="window.__xss=1">';
  const xssNote = "<script>window.__xss=1</script>";
  const xssReason =
    '<img src=x onerror="window.__xss=1"><script>window.__xss=2</script>';

  await createGuestOrder(request, xssName, xssNote);

  const cancelledReference = await createGuestOrder(request);
  const cancelled = await request.post(`${API_URL}/api/v1/orders/cancel`, {
    data: {
      reference: cancelledReference,
      phone: CUSTOMER_PHONE,
      reason: xssReason,
    },
    headers: { Accept: "application/json" },
  });
  expect(cancelled.status()).toBe(200);

  let dialogOpened = false;
  page.on("dialog", async (dialog) => {
    dialogOpened = true;
    await dialog.dismiss();
  });

  await loginAsRestaurant(page);
  await page.getByRole("link", { name: "Gérer les commandes" }).click();

  await expect(page.getByText(xssName).first()).toBeVisible();
  await expect(page.getByText(xssNote).first()).toBeVisible();

  const cancelledCard = page
    .getByTestId("restaurant-order-card")
    .filter({ hasText: cancelledReference });
  await expect(cancelledCard).toContainText(xssReason);

  const executed = await page.evaluate(
    () => (window as unknown as { __xss?: number }).__xss,
  );

  expect(executed).toBeUndefined();
  expect(dialogOpened).toBe(false);
});
