import { createHmac } from "node:crypto";
import { expect, test, type APIRequestContext } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL, WEB_URL } from "./config";

/**
 * Paiement Mobile Money de bout en bout (ticket #82, ADR-032).
 *
 * Le provider `fake` remplace FedaPay quand il est configuré côté API
 * (`PAYMENT_PROVIDER=fake`). Le test intercepte l'URL de checkout factice,
 * poste un webhook signé exactement comme FedaPay, puis vérifie le retour
 * navigateur et la visibilité restaurant. Sans provider fake, il s'ignore :
 * le smoke FedaPay sandbox avec de vraies clés reste manuel.
 */

const PASSWORD = "un-mot-de-passe-solide";
const CUSTOMER_NAME = "Awa E2E Paiement";
const CUSTOMER_PHONE = "+229 90 00 00 82";
const FAKE_DOMAIN = "https://fake-payments.test";

interface Fixture {
  restaurant_id: number;
  slug: string;
  email: string;
  dish_id: number;
  dish_name: string;
}

let provider = "fedapay";
let webhookSecret = "";
let fixture: Fixture | undefined;
let orderCount = 0;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  provider = runApiTinker("echo config('payments.provider');");
  webhookSecret = runApiTinker("echo config('payments.fake.webhook_secret');");

  if (provider !== "fake") {
    return;
  }

  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  const email = `e2e-payment-${token}@example.test`;
  const slug = `e2e-payment-${token}`;

  const output = runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'E2E Paiement', 'email' => ${JSON.stringify(email)}, 'phone' => '+22990000882', 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => 'Paiement E2E', 'slug' => ${JSON.stringify(slug)}, 'description' => 'Restaurant du paiement E2E.', 'phone' => '+22990000882', 'email' => ${JSON.stringify(email)}, 'address' => '8 rue du Paiement', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 0, 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$category = App\\Models\\Category::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Plats E2E', 'display_order' => 1]); ` +
      `$dish = App\\Models\\Dish::factory()->create(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'name' => 'Attiéké Paiement E2E', 'price' => 2500, 'ingredients' => [], 'allergens' => [], 'is_available' => true]); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'slug' => $restaurant->slug, 'email' => $user->email, 'dish_id' => $dish->id, 'dish_name' => $dish->name]);`,
  );

  fixture = JSON.parse(output) as Fixture;
});

test.afterAll(() => {
  if (fixture === undefined) {
    return;
  }

  runApiTinker(
    `DB::statement("SELECT set_config('nudutin.payment_event_prune', 'on', false)"); ` +
      `DB::table('orders')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('analytics_events')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('restaurant_daily_stats')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `App\\Models\\Restaurant::withTrashed()->find(${fixture.restaurant_id})?->forceDelete(); ` +
      `App\\Models\\User::where('email', ${JSON.stringify(fixture.email)})->delete(); ` +
      `DB::statement("SELECT set_config('nudutin.payment_event_prune', 'off', false)");`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

function skipWhenProviderIsNotFake(): void {
  test.skip(
    provider !== "fake",
    "PAYMENT_PROVIDER=fake requis pour le parcours e2e sans clés FedaPay.",
  );
}

interface PaymentInfo {
  order_reference: string;
  merchant_reference: string;
  provider_reference: string;
  amount: number;
  currency: string;
}

function paymentInfo(providerReference: string): PaymentInfo {
  const output = runApiTinker(
    `$payment = App\\Models\\Payment::where('provider_reference', ${JSON.stringify(providerReference)})->firstOrFail(); ` +
      `echo json_encode(['order_reference' => $payment->order->reference, 'merchant_reference' => $payment->merchant_reference, 'provider_reference' => (string) $payment->provider_reference, 'amount' => (int) $payment->amount, 'currency' => (string) $payment->currency]);`,
  );

  return JSON.parse(output) as PaymentInfo;
}

function signPayload(payload: string): string {
  const timestamp = Math.floor(Date.now() / 1000);

  return `t=${timestamp},s=${createHmac("sha256", webhookSecret)
    .update(`${timestamp}.${payload}`)
    .digest("hex")}`;
}

async function approvePayment(
  request: APIRequestContext,
  info: PaymentInfo,
): Promise<void> {
  const payload = JSON.stringify({
    id: `evt-e2e-${Date.now()}-${Math.random().toString(16).slice(2, 8)}`,
    name: "transaction.approved",
    object_id: info.provider_reference,
    object: {
      id: info.provider_reference,
      merchant_reference: info.merchant_reference,
      // FedaPay sandbox exprime le montant en unités XOF, pas en centimes.
      amount: Math.floor(info.amount / 100),
      currency: { iso: info.currency },
      status: "approved",
    },
  });

  const response = await request.post(`${API_URL}/api/v1/webhooks/fedapay`, {
    data: payload,
    headers: {
      "Content-Type": "application/json",
      "X-FEDAPAY-SIGNATURE": signPayload(payload),
    },
  });

  expect(response.status()).toBe(200);
}

async function declinePayment(
  request: APIRequestContext,
  info: PaymentInfo,
): Promise<void> {
  const payload = JSON.stringify({
    id: `evt-e2e-${Date.now()}-${Math.random().toString(16).slice(2, 8)}`,
    name: "transaction.declined",
    object_id: info.provider_reference,
    object: {
      id: info.provider_reference,
      merchant_reference: info.merchant_reference,
      amount: Math.floor(info.amount / 100),
      currency: { iso: info.currency },
      status: "declined",
    },
  });

  const response = await request.post(`${API_URL}/api/v1/webhooks/fedapay`, {
    data: payload,
    headers: {
      "Content-Type": "application/json",
      "X-FEDAPAY-SIGNATURE": signPayload(payload),
    },
  });

  expect(response.status()).toBe(200);
}

async function createOnlineOrder(
  request: APIRequestContext,
): Promise<{ reference: string; startUrl: string }> {
  if (fixture === undefined) {
    throw new Error("Fixture e2e paiement absente.");
  }

  orderCount++;

  const response = await request.post(`${API_URL}/api/v1/orders`, {
    data: {
      restaurant_id: fixture.restaurant_id,
      fulfillment_type: "pickup",
      customer_name: CUSTOMER_NAME,
      customer_phone: CUSTOMER_PHONE,
      delivery_address: null,
      delivery_notes: null,
      payment_method: "mobile_money",
      idempotency_key: `e2e-payment-${Date.now()}-${orderCount}`,
      items: [{ dish_id: fixture.dish_id, quantity: 1 }],
    },
    headers: { Accept: "application/json" },
  });

  expect(response.status()).toBe(201);

  const body = await response.json();

  return {
    reference: body.order.reference as string,
    startUrl: body.order.payment_start_url as string,
  };
}

async function loginAsRestaurant(
  page: import("@playwright/test").Page,
): Promise<void> {
  if (fixture === undefined) {
    throw new Error("Fixture e2e paiement absente.");
  }

  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(fixture.email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);
}

test("checkout Mobile Money, retour signé et commande payée visible", async ({
  page,
  request,
}) => {
  skipWhenProviderIsNotFake();

  if (fixture === undefined) {
    throw new Error("Fixture e2e paiement absente.");
  }

  let providerReference = "";

  await page.route(`${FAKE_DOMAIN}/**`, async (route) => {
    providerReference = route.request().url().split("/").pop() ?? "";

    await route.fulfill({
      status: 303,
      headers: { Location: `${WEB_URL}/fr/paiement/retour` },
    });
  });

  await page.goto(`/fr/restaurants/${fixture.slug}`);
  await page
    .getByRole("button", {
      name: `Ajouter ${fixture.dish_name} au panier`,
    })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  await page.getByLabel("Votre nom").fill(CUSTOMER_NAME);
  await page.getByLabel("Votre téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("radio", { name: /Mobile Money/ }).check();
  await page.getByRole("button", { name: "Confirmer la commande" }).click();

  await expect(page).toHaveURL(/\/fr\/paiement\/retour$/);
  await expect(page.getByTestId("payment-return-status")).toHaveText(
    "En attente",
  );
  expect(providerReference).not.toBe("");

  const info = paymentInfo(providerReference);
  const orderReference = info.order_reference;

  await approvePayment(request, info);
  await page.getByRole("button", { name: "Actualiser" }).click();

  await expect(page.getByTestId("payment-return-status")).toHaveText("Payé");
  await expect(page.getByText("Paiement confirmé").first()).toBeVisible();

  await page.getByRole("link", { name: "Voir ma commande" }).click();
  await expect(
    page.getByTestId("confirmation-summary").getByTestId("order-reference"),
  ).toHaveText(orderReference);
  await expect(page.getByTestId("payment-succeeded")).toBeVisible();

  await loginAsRestaurant(page);
  await page.getByRole("link", { name: "Gérer les commandes" }).click();
  await expect(
    page.getByTestId("restaurant-order-card").filter({ hasText: orderReference }),
  ).toBeVisible();
});

test("paiement refusé, relance puis succès sans changer de commande", async ({
  page,
  request,
}) => {
  skipWhenProviderIsNotFake();

  if (fixture === undefined) {
    throw new Error("Fixture e2e paiement absente.");
  }

  let providerReference = "";

  await page.route(`${FAKE_DOMAIN}/**`, async (route) => {
    providerReference = route.request().url().split("/").pop() ?? "";

    await route.fulfill({
      status: 303,
      headers: { Location: `${WEB_URL}/fr/paiement/retour` },
    });
  });

  await page.goto(`/fr/restaurants/${fixture.slug}`);
  await page
    .getByRole("button", {
      name: `Ajouter ${fixture.dish_name} au panier`,
    })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  await page.getByLabel("Votre nom").fill(CUSTOMER_NAME);
  await page.getByLabel("Votre téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("radio", { name: /Mobile Money/ }).check();
  await page.getByRole("button", { name: "Confirmer la commande" }).click();

  await expect(page).toHaveURL(/\/fr\/paiement\/retour$/);
  const firstProviderReference = providerReference;
  expect(firstProviderReference).not.toBe("");

  const firstInfo = paymentInfo(firstProviderReference);
  await declinePayment(request, firstInfo);

  await page.getByRole("button", { name: "Actualiser" }).click();
  await expect(page.getByTestId("payment-return-status")).toHaveText("Refusé");
  await expect(page.getByTestId("payment-retry")).toBeVisible();

  await page.getByTestId("payment-retry").click();

  await expect(page).toHaveURL(/\/fr\/paiement\/retour$/);
  await expect(page.getByTestId("payment-return-status")).toHaveText(
    "En attente",
  );

  expect(providerReference).not.toBe("");
  expect(providerReference).not.toBe(firstProviderReference);

  const secondInfo = paymentInfo(providerReference);
  expect(secondInfo.order_reference).toBe(firstInfo.order_reference);
  expect(secondInfo.merchant_reference).not.toBe(firstInfo.merchant_reference);

  await approvePayment(request, secondInfo);
  await page.getByRole("button", { name: "Actualiser" }).click();

  await expect(page.getByTestId("payment-return-status")).toHaveText("Payé");
  await expect(page.getByText("Paiement confirmé").first()).toBeVisible();
});

test("une commande en ligne non payée reste invisible du restaurant", async ({
  page,
  request,
}) => {
  skipWhenProviderIsNotFake();

  const order = await createOnlineOrder(request);

  await loginAsRestaurant(page);
  await page.getByRole("link", { name: "Gérer les commandes" }).click();
  await expect(page.getByTestId("restaurant-order-card")).toHaveCount(0);

  const initiated = await request.post(order.startUrl, {
    headers: { Accept: "application/json" },
  });
  expect(initiated.status()).toBe(200);

  const merchantReference = (await initiated.json()).payment.reference as string;
  const info = paymentInfo(
    runApiTinker(
      `$payment = App\\Models\\Payment::where('merchant_reference', ${JSON.stringify(merchantReference)})->firstOrFail(); echo $payment->provider_reference;`,
    ),
  );

  await approvePayment(request, info);

  await page.reload();
  await expect(
    page.getByTestId("restaurant-order-card").filter({ hasText: order.reference }),
  ).toBeVisible();
});
