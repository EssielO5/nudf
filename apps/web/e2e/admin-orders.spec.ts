import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Back-office admin des commandes (ticket #75).
 *
 * L'admin retrouve une commande par la liste, filtre par statut, restaurant et
 * période, ouvre le détail en lecture seule, puis révèle explicitement les
 * coordonnées. La fixture est supprimée en fin de test, audit compris.
 */

const PASSWORD = "un-mot-de-passe-solide";
const ADMIN_EMAIL = "admin@demo.nudutin.test";
const CUSTOMER_PHONE = "+2290197000075";
const CUSTOMER_ADDRESS = "45 rue du Support E2E, Cotonou";
const CUSTOMER_NAME =
  'Awa Support <img src=x onerror="window.__adminXss=1">';
const CUSTOMER_NOTE = "<script>window.__adminXss=2</script>";

interface Fixture {
  restaurant_id: number;
  order_id: number;
  reference: string;
  restaurant_name: string;
  email: string;
}

let fixture: Fixture;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  const email = `e2e-admin-orders-${token}@example.test`;
  const restaurantName = `Support E2E ${token}`;
  const reference = `ADM-${token}`.toUpperCase();

  const output = runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'E2E Admin Orders', 'email' => ${JSON.stringify(email)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => ${JSON.stringify(restaurantName)}, 'slug' => ${JSON.stringify(`support-e2e-${token}`)}, 'description' => 'Restaurant du support admin E2E.', 'phone' => '+2290197000075', 'email' => ${JSON.stringify(email)}, 'address' => '4 rue du Support', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'delivery_fee' => 500, 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$order = App\\Models\\Order::factory()->create(['restaurant_id' => $restaurant->id, 'client_id' => null, 'reference' => ${JSON.stringify(reference)}, 'status' => 'confirmed', 'fulfillment_type' => 'restaurant_delivery', 'customer_name' => ${JSON.stringify(CUSTOMER_NAME)}, 'delivery_phone' => ${JSON.stringify(CUSTOMER_PHONE)}, 'delivery_address' => ${JSON.stringify(CUSTOMER_ADDRESS)}, 'delivery_notes' => ${JSON.stringify(CUSTOMER_NOTE)}, 'payment_method' => 'cash', 'payment_status' => 'pending', 'subtotal' => 5000, 'delivery_fee' => 500, 'total' => 5500, 'currency' => 'XOF', 'confirmed_at' => now()]); ` +
      `$order->items()->create(['dish_id' => 1, 'dish_name' => 'Attiéké support', 'quantity' => 2, 'unit_price' => 2500, 'total_price' => 5000]); ` +
      `echo json_encode(['restaurant_id' => $restaurant->id, 'order_id' => $order->id, 'reference' => $order->reference, 'restaurant_name' => $restaurant->name, 'email' => $user->email]);`,
  );

  fixture = JSON.parse(output) as Fixture;
});

test.afterAll(() => {
  if (fixture === undefined) {
    return;
  }

  const { restaurant_id, order_id, email } = fixture;

  runApiTinker(
    "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      `Illuminate\\Support\\Facades\\DB::table('audit_events')->where('subject_type', 'order')->where('subject_id', ${order_id})->delete(); ` +
      `Illuminate\\Support\\Facades\\DB::table('audit_events')->where('subject_type', 'restaurant')->where('subject_id', ${restaurant_id})->delete(); ` +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      `Illuminate\\Support\\Facades\\DB::table('analytics_events')->where('restaurant_id', ${restaurant_id})->delete(); ` +
      `Illuminate\\Support\\Facades\\DB::table('restaurant_daily_stats')->where('restaurant_id', ${restaurant_id})->delete(); ` +
      `App\\Models\\Order::withTrashed()->where('restaurant_id', ${restaurant_id})->forceDelete(); ` +
      `App\\Models\\Restaurant::withTrashed()->find(${restaurant_id})?->forceDelete(); ` +
      `App\\Models\\User::where('email', ${JSON.stringify(email)})->delete();`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

test("l'admin filtre, consulte sans modifier et révèle les coordonnées", async ({
  page,
}) => {
  const dialogs: string[] = [];
  page.on("dialog", async (dialog) => {
    dialogs.push(dialog.message());
    await dialog.dismiss();
  });

  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await page.getByRole("link", { name: "Ouvrir l'espace admin" }).click();
  await expect(page).toHaveURL(/\/fr\/admin\/restaurants/);

  await page.getByRole("link", { name: "Commandes" }).click();
  await expect(page).toHaveURL(/\/fr\/admin\/commandes$/);
  await expect(
    page.getByRole("heading", { level: 1, name: "Commandes de la plateforme" }),
  ).toBeVisible();
  await expect(
    page.getByText("Lecture seule : l'admin ne peut ni accepter", {
      exact: false,
    }),
  ).toBeVisible();

  // La table et les filtres sont annoncés aux technologies d'assistance.
  const table = page.getByRole("table", {
    name: "Liste paginée des commandes",
  });
  await expect(table).toBeVisible();
  await expect(
    table.getByRole("columnheader", { name: "Référence" }),
  ).toBeVisible();
  await expect(
    page.getByRole("combobox", { name: "Statut" }),
  ).toBeVisible();
  await expect(
    page.getByRole("combobox", { name: "Restaurant" }),
  ).toBeVisible();
  await expect(page.getByLabel("Du", { exact: true })).toBeVisible();
  await expect(page.getByLabel("Au", { exact: true })).toBeVisible();

  // Filtres atteignables au clavier.
  const statusFilter = page.getByRole("combobox", { name: "Statut" });
  await statusFilter.focus();
  await expect(statusFilter).toBeFocused();

  // Filtre par statut.
  await page.getByRole("combobox", { name: "Statut" }).selectOption("confirmed");
  await page.getByRole("button", { name: "Appliquer les filtres" }).click();
  await expect(page).toHaveURL(/status=confirmed/);

  // Recherche d'un restaurant (#80) : la liste est bornée, la recherche par
  // nom la restreint, et le champ est atteignable au clavier.
  const restaurantSearch = page.getByRole("searchbox", {
    name: "Rechercher un restaurant",
  });
  await restaurantSearch.focus();
  await expect(restaurantSearch).toBeFocused();
  await restaurantSearch.fill(fixture.restaurant_name);
  await page.getByRole("button", { name: "Appliquer les filtres" }).click();
  await expect(page).toHaveURL(/restaurant_q=/);
  await expect(
    page.getByRole("combobox", { name: "Restaurant" }).locator("option"),
  ).toHaveCount(2);

  // Filtre par restaurant puis période.
  await page
    .getByRole("combobox", { name: "Restaurant" })
    .selectOption({ label: fixture.restaurant_name });
  await page.getByLabel("Du", { exact: true }).fill("2020-01-01");
  await page.getByLabel("Au", { exact: true }).fill("2099-12-31");
  await page.getByRole("button", { name: "Appliquer les filtres" }).click();

  const row = page
    .getByTestId("admin-order-row")
    .filter({ hasText: fixture.reference });
  await expect(row).toBeVisible();

  // La fiche sélectionnée reste proposée même quand une nouvelle recherche
  // ne la retrouve plus (hors liste bornée).
  await restaurantSearch.fill("zz-aucun-restaurant-ne-correspond");
  await page.getByRole("button", { name: "Appliquer les filtres" }).click();
  await expect(
    page
      .getByRole("combobox", { name: "Restaurant" })
      .locator("option", { hasText: fixture.restaurant_name }),
  ).toHaveCount(1);
  await expect(row).toBeVisible();
  await expect(row).toContainText("Commande invitée");
  await expect(row).toContainText("Acceptée");

  const detailLink = row.getByRole("link", {
    name: `Ouvrir le détail de la commande ${fixture.reference}`,
  });
  await detailLink.focus();
  await expect(detailLink).toBeFocused();
  await detailLink.click();
  await expect(page).toHaveURL(
    new RegExp(`/fr/admin/commandes/${fixture.order_id}$`),
  );

  const detail = page.getByTestId("admin-order-detail");
  await expect(
    detail.getByRole("heading", { level: 1, name: `Commande ${fixture.reference}` }),
  ).toBeVisible();
  await expect(detail).toContainText(fixture.restaurant_name);
  await expect(detail).toContainText("Attiéké support");

  // Coordonnées masquées et aucune action de statut.
  await expect(page.getByTestId("admin-order-phone")).not.toHaveText(
    CUSTOMER_PHONE,
  );
  await expect(page.getByTestId("admin-order-phone")).toContainText("*");
  await expect(page.getByTestId("admin-order-address")).toHaveText("Masqué");
  await expect(page.getByTestId("admin-order-notes")).toHaveText("Masqué");
  await expect(
    page.getByRole("button", { name: "Accepter", exact: true }),
  ).toHaveCount(0);
  await expect(
    page.getByRole("button", { name: "Refuser", exact: true }),
  ).toHaveCount(0);

  // Révélation explicite et rendu complet.
  await page.getByTestId("admin-order-reveal").click();
  await expect(page.getByTestId("admin-order-phone")).toHaveText(
    CUSTOMER_PHONE,
  );
  await expect(page.getByTestId("admin-order-address")).toHaveText(
    CUSTOMER_ADDRESS,
  );
  await expect(page.getByTestId("admin-order-notes")).toHaveText(CUSTOMER_NOTE);
  await expect(page.getByTestId("admin-order-detail-notice")).toContainText(
    "Cet accès est journalisé",
  );

  // Les textes du client restent du texte, même après révélation.
  const executed = await page.evaluate(
    () => (window as unknown as { __adminXss?: number }).__adminXss,
  );
  expect(executed).toBeUndefined();
  expect(dialogs).toEqual([]);
});
