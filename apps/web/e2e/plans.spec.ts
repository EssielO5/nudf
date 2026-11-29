import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Plans et abonnement gratuit (ticket #85, ADR-033).
 *
 * L'admin assigne une offre active à un restaurant, puis le restaurateur voit
 * le nom du plan et son statut dans son tableau de bord. Aucun paiement n'est
 * déclenché : le plan reste une donnée d'exploitation.
 */

const PASSWORD = "un-mot-de-passe-solide";
const ADMIN_EMAIL = "admin@demo.nudutin.test";

interface Fixture {
  restaurant_id: number;
  restaurant_name: string;
  owner_email: string;
  plan_code: string;
  plan_name: string;
}

let fixture: Fixture;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  const ownerEmail = `e2e-plan-owner-${token}@example.test`;
  const planCode = `plan-e2e-${token}`.toLowerCase();
  const planName = "Plan de test #85";
  const restaurantName = `Plans E2E ${token}`;

  const output = runApiTinker(
    `$owner = new App\\Models\\User(); ` +
      `$owner->forceFill(['name' => 'E2E Owner Plans', 'email' => ${JSON.stringify(ownerEmail)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $owner->id, 'name' => ${JSON.stringify(restaurantName)}, 'slug' => ${JSON.stringify(`plans-e2e-${token}`)}, 'description' => 'Restaurant du test plans E2E.', 'phone' => '+2290198000085', 'email' => ${JSON.stringify(ownerEmail)}, 'address' => '5 rue des Plans', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 0, 'is_verified' => false, 'is_active' => true, 'onboarding_status' => 'pending'])->save(); ` +
      `$plan = new App\\Models\\Plan(); ` +
      `$plan->forceFill(['code' => ${JSON.stringify(planCode)}, 'name' => ${JSON.stringify(planName)}, 'price' => 0, 'currency' => 'XOF', 'period' => 'month', 'limits' => ['max_dishes' => 0], 'is_active' => true])->save(); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'restaurant_name' => $restaurant->name, 'owner_email' => $owner->email, 'plan_code' => $plan->code, 'plan_name' => $plan->name]);`,
  );

  fixture = JSON.parse(output) as Fixture;
});

test.afterAll(() => {
  if (fixture === undefined) {
    return;
  }

  const { restaurant_id, owner_email, plan_code } = fixture;

  runApiTinker(
    "DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      `$subscriptionIds = DB::table('subscriptions')->where('restaurant_id', ${restaurant_id})->pluck('id'); ` +
      `DB::table('audit_events')->where('subject_type', 'subscription')->whereIn('subject_id', $subscriptionIds)->delete(); ` +
      `DB::table('audit_events')->where('subject_type', 'restaurant')->where('subject_id', ${restaurant_id})->delete(); ` +
      "DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      `DB::table('subscriptions')->where('restaurant_id', ${restaurant_id})->delete(); ` +
      `DB::table('plans')->where('code', ${JSON.stringify(plan_code)})->delete(); ` +
      `App\\Models\\Restaurant::withTrashed()->find(${restaurant_id})?->forceDelete(); ` +
      `App\\Models\\User::where('email', ${JSON.stringify(owner_email)})->delete();`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

test("l'admin assigne un plan, le restaurateur le voit", async ({ page }) => {
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await page.goto("/fr/admin/restaurants");

  const card = page
    .getByTestId("admin-restaurant")
    .filter({ hasText: fixture.restaurant_name });
  await expect(card).toBeVisible();

  const assignment = card.getByTestId("admin-plan-assignment");
  await expect(assignment.getByTestId("admin-plan-current")).toHaveText(
    "Gratuit (par défaut)",
  );

  await assignment
    .getByLabel("Plan")
    .selectOption(fixture.plan_code);
  await assignment.getByRole("button", { name: "Assigner le plan" }).click();

  await expect(assignment.getByTestId("admin-plan-notice")).toContainText(
    "Plan assigné",
  );
  await expect(assignment.getByTestId("admin-plan-notice")).toContainText(
    fixture.plan_name,
  );
  await expect(assignment.getByTestId("admin-plan-current")).toHaveText(
    fixture.plan_name,
  );

  // Nouvelle session restaurateur : le plan et son statut viennent de l'API.
  await page.context().clearCookies();
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(fixture.owner_email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await expect(page.getByTestId("dashboard-plan")).toHaveText(
    fixture.plan_name,
  );
  await expect(page.getByTestId("dashboard-plan-status")).toHaveText("Actif");
  await expect(page.getByTestId("dashboard-plan-price")).toHaveText("Sans frais");
  await expect(page.getByTestId("dashboard-plan-billing")).toContainText(
    "Aucune facturation automatique",
  );
});
