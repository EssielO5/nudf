import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Mode démo de bout en bout (ADR-035).
 *
 * `PAYMENT_PROVIDER=demo` côté API : le paiement est simulé et validé tout de
 * suite, sans page de checkout. Deux parcours : une commande payée en démo,
 * puis la souscription d'une offre payante par le restaurateur. Sans le mode
 * démo, les tests s'ignorent (les autres specs de paiement restent valides).
 */

const PASSWORD = "un-mot-de-passe-solide";
const CUSTOMER_NAME = "Awa E2E Demo";
const CUSTOMER_PHONE = "+229 90 00 00 83";
const BANNER = "Mode démo : paiement simulé, aucun argent n'est prélevé";

interface Fixture {
  restaurant_id: number;
  slug: string;
  email: string;
  dish_name: string;
}

let provider = "";
let fixture: Fixture | undefined;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  provider = runApiTinker("echo config('payments.provider');");

  if (provider !== "demo") {
    return;
  }

  // Offres de démonstration à prix provisoires (idempotent).
  runApiTinker(
    "Artisan::call('db:seed', ['--class' => Database\\Seeders\\PaidPlanSeeder::class, '--force' => true]);",
  );

  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  const email = `e2e-demo-${token}@example.test`;
  const slug = `e2e-demo-${token}`;

  const output = runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'E2E Demo', 'email' => ${JSON.stringify(email)}, 'phone' => '+22990000883', 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => 'Demo E2E', 'slug' => ${JSON.stringify(slug)}, 'description' => 'Restaurant du mode démo E2E.', 'phone' => '+22990000883', 'email' => ${JSON.stringify(email)}, 'address' => '9 rue du Demo', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 0, 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$category = App\\Models\\Category::factory()->create(['restaurant_id' => $restaurant->id, 'name' => 'Plats E2E', 'display_order' => 1]); ` +
      `$dish = App\\Models\\Dish::factory()->create(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'name' => 'Attiéké Demo E2E', 'price' => 2500, 'ingredients' => [], 'allergens' => [], 'is_available' => true]); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'slug' => $restaurant->slug, 'email' => $user->email, 'dish_name' => $dish->name]);`,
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
      `DB::table('subscription_payments')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
      `DB::table('subscriptions')->where('restaurant_id', ${fixture.restaurant_id})->delete(); ` +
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

function skipWhenNotDemo(): void {
  test.skip(
    provider !== "demo",
    "PAYMENT_PROVIDER=demo requis pour le parcours e2e du mode démo.",
  );
}

test("commande payée en démo, sans checkout externe", async ({ page }) => {
  skipWhenNotDemo();

  if (fixture === undefined) {
    throw new Error("Fixture e2e démo absente.");
  }

  // Aucun appel vers une page de checkout externe ne doit partir.
  const external: string[] = [];
  page.on("request", (request) => {
    const url = request.url();

    if (url.includes("fake-payments.test") || url.includes("fedapay")) {
      external.push(url);
    }
  });

  await page.goto(`/fr/restaurants/${fixture.slug}`);
  await page
    .getByRole("button", { name: `Ajouter ${fixture.dish_name} au panier` })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  await expect(page.getByTestId("demo-banner")).toHaveText(BANNER);

  await page.getByLabel("Votre nom").fill(CUSTOMER_NAME);
  await page.getByLabel("Votre téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("radio", { name: /Mobile Money/ }).check();
  await page.getByRole("button", { name: "Confirmer la commande" }).click();

  await expect(page).toHaveURL(/\/fr\/paiement\/retour$/);
  await expect(page.getByTestId("payment-return-status")).toHaveText("Payé");
  await expect(page.getByTestId("demo-banner")).toBeVisible();

  await page.getByRole("link", { name: "Voir ma commande" }).click();
  await expect(page.getByTestId("payment-succeeded")).toBeVisible();

  expect(external).toEqual([]);
});

test("souscription d'une offre payante en démo", async ({ page }) => {
  skipWhenNotDemo();

  if (fixture === undefined) {
    throw new Error("Fixture e2e démo absente.");
  }

  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(fixture.email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await expect(page.getByTestId("demo-banner")).toHaveText(BANNER);
  await expect(page.getByTestId("plan-picker")).toBeVisible();
  await expect(page.getByTestId("plan-free-current")).toBeVisible();

  await page.getByRole("button", { name: "Souscrire à Pro" }).click();

  await expect(page.getByTestId("plan-pro-current")).toBeVisible();
  await expect(page.getByText("Paiement simulé validé")).toBeVisible();

  // Rechargé : l'offre reste active côté serveur.
  await page.reload();
  await expect(page.getByTestId("plan-pro-current")).toBeVisible();
});
