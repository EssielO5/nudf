import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL, WEB_URL } from "./config";

/**
 * Parcours du menu restaurateur connecté (ticket #62).
 *
 * Le compte et une catégorie de départ sont posés en base par tinker pour
 * garder le scénario centré sur l'édition. Le test crée, renomme, réordonne,
 * bascule, vérifie puis supprime depuis l'écran réel, et relit la fiche
 * publique après chaque étape attendue.
 */

const PASSWORD = "un-mot-de-passe-solide";

let email = "";
let slug = "";
let categoryName = "";
let fixtureDishName = "";

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  email = `e2e-menu-${token}@example.test`;
  slug = `chez-menu-${token}`;
  categoryName = `Entrées ${token}`;
  fixtureDishName = `Salade ${token}`;
  const restaurantName = `Chez Menu ${token}`;
  const phone = `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;

  runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'Menu E2E', 'email' => ${JSON.stringify(email)}, 'phone' => ${JSON.stringify(phone)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => ${JSON.stringify(restaurantName)}, 'slug' => ${JSON.stringify(slug)}, 'description' => 'Menu de test.', 'phone' => ${JSON.stringify(phone)}, 'email' => ${JSON.stringify(email)}, 'address' => '2 rue du Menu', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$category = new App\\Models\\Category(); ` +
      `$category->forceFill(['restaurant_id' => $restaurant->id, 'name' => ${JSON.stringify(categoryName)}, 'description' => null, 'display_order' => 0])->save(); ` +
      `$dish = new App\\Models\\Dish(); ` +
      `$dish->forceFill(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'name' => ${JSON.stringify(fixtureDishName)}, 'description' => 'Salade de départ.', 'price' => 150000, 'ingredients' => ['salade'], 'allergens' => [], 'is_available' => true, 'is_featured' => false, 'preparation_time' => 10])->save(); ` +
      "echo 'menu fixture created';",
  );
});

test.beforeEach(() => {
  // Quotas auth et lectures publiques partagés entre les tests de la suite.
  clearApiCache();
});

test.afterAll(() => {
  if (email === "") {
    return;
  }

  runApiTinker(
    `$user = App\\Models\\User::where('email', ${JSON.stringify(email)})->first(); ` +
      "if ($user) { $ids = $user->restaurants()->pluck('id')->all(); " +
      "$categoryIds = Illuminate\\Support\\Facades\\DB::table('categories')->whereIn('restaurant_id', $ids)->pluck('id')->all(); " +
      "$dishIds = Illuminate\\Support\\Facades\\DB::table('dishes')->whereIn('restaurant_id', $ids)->pluck('id')->all(); " +
      "$subjectIds = array_merge($ids, $categoryIds, $dishIds); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('audit_events')->whereIn('subject_type', ['restaurant', 'category', 'dish'])->whereIn('subject_id', $subjectIds)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('analytics_events')->whereIn('restaurant_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::table('restaurant_daily_stats')->whereIn('restaurant_id', $ids)->delete(); " +
      "App\\Models\\Restaurant::withTrashed()->whereIn('id', $ids)->forceDelete(); " +
      "$user->delete(); } echo 'menu fixture cleaned';",
  );
});

test("restaurateur gère son menu complet et le public suit", async ({ page }) => {
  const token = Math.random().toString(16).slice(2, 8);
  const newCategoryName = `Desserts ${token}`;
  const dishName = `Riz menu ${token}`;
  const editedDishName = `Riz modifié ${token}`;
  const description = `Plat de test ${token} <script>alert('xss-menu')</script>`;
  const dialogs: string[] = [];

  page.on("dialog", async (dialog) => {
    dialogs.push(dialog.message());
    await dialog.accept();
  });

  // Connexion restaurateur.
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await expect(
    page.getByRole("heading", { name: "Gérer votre menu" }),
  ).toBeVisible();

  // Créer une catégorie.
  await page.getByRole("button", { name: "Ajouter une catégorie" }).click();
  await page.getByLabel("Nom de la catégorie").fill(newCategoryName);
  const [createCategoryResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().endsWith("/api/v1/restaurant/categories") &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Enregistrer la catégorie" }).click(),
  ]);
  expect(createCategoryResponse.status()).toBe(201);
  await expect(
    page.getByRole("heading", { level: 4, name: newCategoryName }),
  ).toBeVisible();

  // Renommer la catégorie.
  await page
    .getByRole("button", { name: `Renommer ${newCategoryName}` })
    .click();
  const renamedCategory = `${newCategoryName} renommée`;
  await page.getByLabel("Nom de la catégorie").fill(renamedCategory);
  const [renameResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/categories/") &&
        response.request().method() === "PUT",
    ),
    page.getByRole("button", { name: "Enregistrer la catégorie" }).click(),
  ]);
  expect(renameResponse.status()).toBe(200);
  await expect(
    page.getByRole("heading", { level: 4, name: renamedCategory }),
  ).toBeVisible();

  // Ajouter un plat dans cette catégorie.
  const categoryCard = page
    .getByRole("heading", { level: 4, name: renamedCategory })
    .locator("xpath=ancestor::section[1]");
  await categoryCard.getByRole("button", { name: "Ajouter un plat" }).click();
  await page.getByLabel("Nom du plat").fill(dishName);
  await page.getByLabel("Description du plat").fill(description);
  await page.getByLabel("Prix (FCFA)").fill("2500");
  await page.getByLabel("Ingrédients").fill("riz, tomate, poulet");
  await page.getByLabel("Allergènes").fill("gluten, lactose");
  await page.getByLabel("Temps de préparation (minutes)").fill("25");

  const [createDishResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().endsWith("/api/v1/restaurant/dishes") &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Enregistrer le plat" }).click(),
  ]);
  expect(createDishResponse.status()).toBe(201);
  await expect(page.getByText(dishName, { exact: true })).toBeVisible();
  await expect(page.getByText("2 500 FCFA", { exact: true })).toBeVisible();
  await expect(page.getByText("gluten, lactose", { exact: false })).toBeVisible();

  // Modifier le plat.
  await page.getByRole("button", { name: `Modifier ${dishName}` }).click();
  await page.getByLabel("Nom du plat").fill(editedDishName);
  await page.getByLabel("Prix (FCFA)").fill("3000");
  const [updateDishResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/dishes/") &&
        response.request().method() === "PUT",
    ),
    page.getByRole("button", { name: "Enregistrer le plat" }).click(),
  ]);
  expect(updateDishResponse.status()).toBe(200);
  await expect(page.getByText(editedDishName, { exact: true })).toBeVisible();
  await expect(page.getByText("3 000 FCFA", { exact: true })).toBeVisible();

  // Basculer la disponibilité.
  const switchButton = page.getByRole("switch", {
    name: `${editedDishName} : Disponible`,
  });
  const [availabilityResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/dishes/") &&
        response.url().endsWith("/availability") &&
        response.request().method() === "PATCH",
    ),
    switchButton.click(),
  ]);
  expect(availabilityResponse.status()).toBe(200);
  await expect(
    page.getByRole("switch", { name: `${editedDishName} : Indisponible` }),
  ).toBeVisible();

  // La fiche publique reflète le plat indisponible.
  await page.goto(`/fr/restaurants/${slug}`);
  const publicRow = page
    .getByRole("listitem")
    .filter({ hasText: editedDishName })
    .first();
  await expect(publicRow).toBeVisible();
  await expect(publicRow).toContainText("Indisponible");
  await expect(publicRow).toContainText("Allergènes : gluten, lactose");

  // Réordonner les catégories et vérifier l'ordre public.
  await page.goto("/fr/restaurateur");
  const [reorderResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().endsWith("/api/v1/restaurant/categories/order") &&
        response.request().method() === "PUT",
    ),
    page.getByRole("button", { name: `Monter ${renamedCategory}` }).click(),
  ]);
  expect(reorderResponse.status()).toBe(200);

  await page.goto(`/fr/restaurants/${slug}`);
  const publicHeadings = await page
    .locator('[data-menu-variant="sections"] h3')
    .allTextContents();
  expect(publicHeadings.slice(0, 2)).toEqual([renamedCategory, categoryName]);

  // Supprimer le plat puis la catégorie devenue vide.
  await page.goto("/fr/restaurateur");
  const [deleteDishResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/dishes/") &&
        response.request().method() === "DELETE",
    ),
    page.getByRole("button", { name: `Supprimer ${editedDishName}` }).click(),
  ]);
  expect(deleteDishResponse.status()).toBe(200);
  await expect(page.getByText(editedDishName, { exact: true })).toHaveCount(0);

  const [deleteCategoryResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/categories/") &&
        response.request().method() === "DELETE",
    ),
    page.getByRole("button", { name: `Supprimer ${renamedCategory}` }).click(),
  ]);
  expect(deleteCategoryResponse.status()).toBe(200);
  await expect(
    page.getByRole("heading", { level: 4, name: renamedCategory }),
  ).toHaveCount(0);

  await page.goto(`/fr/restaurants/${slug}`);
  await expect(page.getByText(editedDishName, { exact: true })).toHaveCount(0);
  await expect(
    page.getByRole("heading", { level: 3, name: renamedCategory }),
  ).toHaveCount(0);
  await expect(
    page.getByRole("heading", { level: 3, name: categoryName }),
  ).toBeVisible();

  // Vérifier le menu du jour et relire le badge public.
  await page.goto("/fr/restaurateur");
  const [verifyResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().endsWith("/api/v1/restaurant/menu/verify") &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Confirmer le menu" }).click(),
  ]);
  expect(verifyResponse.status()).toBe(200);
  await expect(page.getByTestId("menu-freshness")).toHaveText(
    "Vérifié aujourd'hui",
  );
  await expect(page.getByTestId("menu-notice")).toContainText("Menu confirmé");

  await page.goto(`/fr/restaurants/${slug}`);
  await expect(page.getByText("Vérifié aujourd'hui").first()).toBeVisible();

  // Le contenu XSS n'a jamais ouvert de boîte de dialogue, seules les deux
  // confirmations de suppression en ont ouvert une.
  expect(dialogs).toHaveLength(2);
  expect(dialogs.some((message) => message.includes("xss-menu"))).toBe(false);
});

test("une écriture de menu sans jeton CSRF est refusée", async ({ request }) => {
  const response = await request.post(
    `${API_URL}/api/v1/restaurant/categories`,
    {
      data: { name: "Sans jeton CSRF" },
      headers: { Origin: WEB_URL, Accept: "application/json" },
    },
  );

  expect(response.status()).toBe(419);
});
