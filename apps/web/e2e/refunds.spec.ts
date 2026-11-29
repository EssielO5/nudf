import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Remboursement manuel et statut client (ticket #84, ADR-019).
 *
 * Un paiement Moov est remboursé par l'admin : la demande est d'abord
 * `manual`, puis l'admin marque le virement effectué. Le client retrouve le
 * statut dans le détail de sa commande. Aucun provider réseau n'est requis.
 */

const PASSWORD = "un-mot-de-passe-solide";
const ADMIN_EMAIL = "admin@demo.nudutin.test";

interface Fixture {
  restaurant_id: number;
  order_id: number;
  reference: string;
  merchant_reference: string;
  email: string;
  total: number;
}

let fixture: Fixture;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  const email = `e2e-refund-${token}@example.test`;
  const reference = `REF-E2E-${token}`.toUpperCase();
  const merchantReference = `PAY-E2E-${token}`.toUpperCase();
  const total = 2500;

  const output = runApiTinker(
    `$client = new App\\Models\\User(); ` +
      `$client->forceFill(['name' => 'E2E Client Remboursement', 'email' => ${JSON.stringify(email)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'client', 'email_verified_at' => now()])->save(); ` +
      `$owner = new App\\Models\\User(); ` +
      `$owner->forceFill(['name' => 'E2E Owner Remboursement', 'email' => ${JSON.stringify(`owner-${email}`)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $owner->id, 'name' => 'Remboursement E2E', 'slug' => ${JSON.stringify(`refund-e2e-${token}`)}, 'description' => 'Restaurant du remboursement E2E.', 'phone' => '+2290198000084', 'email' => ${JSON.stringify(`owner-${email}`)}, 'address' => '4 rue du Remboursement', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 0, 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$order = App\\Models\\Order::factory()->create(['restaurant_id' => $restaurant->id, 'client_id' => $client->id, 'reference' => ${JSON.stringify(reference)}, 'status' => 'delivered', 'fulfillment_type' => 'pickup', 'customer_name' => 'E2E Client Remboursement', 'delivery_phone' => '+2290198000084', 'delivery_address' => null, 'delivery_notes' => null, 'payment_method' => 'mobile_money', 'payment_status' => 'captured', 'subtotal' => ${total}, 'delivery_fee' => 0, 'total' => ${total}, 'currency' => 'XOF', 'paid_at' => now(), 'delivered_at' => now()]); ` +
      `$order->items()->create(['dish_id' => 1, 'dish_name' => 'Attiéké remboursement', 'quantity' => 1, 'unit_price' => ${total}, 'total_price' => ${total}]); ` +
      `App\\Models\\Payment::create(['order_id' => $order->id, 'provider' => 'fake', 'merchant_reference' => ${JSON.stringify(merchantReference)}, 'provider_reference' => ${JSON.stringify(`FAKE-${token}`)}, 'method' => 'moov_money', 'status' => 'approved', 'amount' => ${total}, 'currency' => 'XOF', 'paid_at' => now()]); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'order_id' => $order->id, 'reference' => $order->reference, 'merchant_reference' => ${JSON.stringify(merchantReference)}, 'email' => $client->email, 'total' => ${total}]);`,
  );

  fixture = JSON.parse(output) as Fixture;
});

test.afterAll(() => {
  if (fixture === undefined) {
    return;
  }

  const { order_id, restaurant_id, email } = fixture;

  runApiTinker(
    "DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      `DB::table('audit_events')->where('subject_type', 'order')->where('subject_id', ${order_id})->delete(); ` +
      `DB::table('audit_events')->where('subject_type', 'restaurant')->where('subject_id', ${restaurant_id})->delete(); ` +
      `$paymentIds = DB::table('payments')->where('order_id', ${order_id})->pluck('id'); ` +
      `$refundIds = DB::table('refunds')->whereIn('payment_id', $paymentIds)->pluck('id'); ` +
      `DB::table('audit_events')->where('subject_type', 'refund')->whereIn('subject_id', $refundIds)->delete(); ` +
      "DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      `DB::table('analytics_events')->where('restaurant_id', ${restaurant_id})->delete(); ` +
      `DB::table('restaurant_daily_stats')->where('restaurant_id', ${restaurant_id})->delete(); ` +
      `App\\Models\\Order::withTrashed()->where('restaurant_id', ${restaurant_id})->forceDelete(); ` +
      `App\\Models\\Restaurant::withTrashed()->find(${restaurant_id})?->forceDelete(); ` +
      `App\\Models\\User::where('email', ${JSON.stringify(email)})->delete(); ` +
      `App\\Models\\User::where('email', ${JSON.stringify(`owner-${email}`)})->delete();`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

test("l'admin rembourse, le client voit le statut", async ({ page }) => {
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await page.goto(`/fr/admin/commandes/${fixture.order_id}`);

  const payment = page
    .getByTestId("admin-payment")
    .filter({ hasText: fixture.merchant_reference });
  await expect(payment).toBeVisible();

  const form = payment.getByTestId("admin-refund-form");
  await expect(form).toBeVisible();
  await form.getByLabel("Montant à rembourser (FCFA)").fill("25");
  await form
    .getByLabel("Motif du remboursement")
    .fill("Commande annulée après préparation.");
  await form
    .getByRole("button", { name: "Enregistrer le remboursement" })
    .click();

  await expect(payment.getByTestId("admin-refund-status")).toHaveText(
    "Manuel à traiter",
  );
  await expect(page.getByTestId("admin-refund-notice")).toContainText(
    "Demande enregistrée",
  );

  await payment.getByTestId("admin-refund-complete").click();
  await expect(payment.getByTestId("admin-refund-status")).toHaveText(
    "Remboursé",
  );
  await expect(payment.getByTestId("admin-payment-status")).toHaveText(
    "Remboursé",
  );

  // Nouvelle session cliente : le statut du remboursement apparaît dans la
  // commande, avec le montant remboursé et le délai manuel.
  await page.context().clearCookies();
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(fixture.email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/compte$/);

  await page.goto(`/fr/compte/commandes/${fixture.reference}`);

  const refund = page.getByTestId("order-refund");
  await expect(refund).toBeVisible();
  await expect(page.getByTestId("order-refund-status")).toHaveText("Remboursé");
  await expect(refund).toContainText("25 FCFA");
  await expect(page.getByTestId("order-refunds")).toContainText(
    "Montant remboursé",
  );
});
