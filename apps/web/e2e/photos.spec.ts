import path from "node:path";
import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL } from "./config";

/**
 * Parcours des photos du restaurant et des plats (ticket #63).
 *
 * Le compte, la fiche, la catégorie et le plat sont posés par tinker pour
 * garder le scénario centré sur les téléversements. Le test choisit trois
 * fichiers comme un restaurateur, vérifie la fiche publique, puis supprime
 * chaque photo et vérifie la disparition côté public.
 */

const PASSWORD = "un-mot-de-passe-solide";

// Photos réelles du jeu de démonstration : le scénario exerce aussi le
// réencodage et le redimensionnement, pas seulement le transport multipart.
const COVER_FIXTURE = path.join(
  process.cwd(),
  "public/images/maquis-hero.jpg",
);
const DISH_FIXTURE = path.join(
  process.cwd(),
  "public/images/restaurants/le-palais-beninois.jpg",
);

let email = "";
let slug = "";
let dishId = 0;
let dishName = "";

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  email = `e2e-photos-${token}@example.test`;
  slug = `chez-photos-${token}`;
  dishName = `Plat photo ${token}`;
  const restaurantName = `Chez Photos ${token}`;
  const phone = `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;

  const output = runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'Photos E2E', 'email' => ${JSON.stringify(email)}, 'phone' => ${JSON.stringify(phone)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => ${JSON.stringify(restaurantName)}, 'slug' => ${JSON.stringify(slug)}, 'description' => 'Photos de test.', 'phone' => ${JSON.stringify(phone)}, 'email' => ${JSON.stringify(email)}, 'address' => '3 rue des Photos', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      `$category = new App\\Models\\Category(); ` +
      `$category->forceFill(['restaurant_id' => $restaurant->id, 'name' => 'Plats photo', 'description' => null, 'display_order' => 0])->save(); ` +
      `$dish = new App\\Models\\Dish(); ` +
      `$dish->forceFill(['restaurant_id' => $restaurant->id, 'category_id' => $category->id, 'name' => ${JSON.stringify(dishName)}, 'description' => 'Plat à photographier.', 'price' => 150000, 'ingredients' => ['riz'], 'allergens' => [], 'is_available' => true, 'is_featured' => false, 'preparation_time' => 20])->save(); ` +
      `echo $dish->id;`,
  );

  dishId = Number(output.trim());

  if (!Number.isInteger(dishId) || dishId < 1) {
    throw new Error(`Identifiant de plat e2e introuvable : ${output}`);
  }
});

test.beforeEach(() => {
  clearApiCache();
});

test.afterAll(() => {
  if (email === "") {
    return;
  }

  runApiTinker(
    `$user = App\\Models\\User::where('email', ${JSON.stringify(email)})->first(); ` +
      "if ($user) { $ids = $user->restaurants()->pluck('id')->all(); " +
      "$restaurants = App\\Models\\Restaurant::withTrashed()->whereIn('id', $ids)->get(); " +
      "foreach ($restaurants as $restaurant) { " +
      "$restaurant->clearMediaCollection('cover'); " +
      "$restaurant->clearMediaCollection('logo'); } " +
      "$dishes = App\\Models\\Dish::withTrashed()->whereIn('restaurant_id', $ids)->get(); " +
      "foreach ($dishes as $dish) { $dish->clearMediaCollection('photo'); } " +
      "$dishIds = $dishes->pluck('id')->all(); " +
      "Illuminate\\Support\\Facades\\DB::table('media')->whereIn('model_id', array_merge($ids, $dishIds))->delete(); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('audit_events')->whereIn('subject_type', ['restaurant', 'dish'])->whereIn('subject_id', array_merge($ids, $dishIds))->delete(); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('analytics_events')->whereIn('restaurant_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::table('restaurant_daily_stats')->whereIn('restaurant_id', $ids)->delete(); " +
      "App\\Models\\Restaurant::withTrashed()->whereIn('id', $ids)->forceDelete(); " +
      "$user->delete(); } echo 'photos fixture cleaned';",
  );
});

async function imageIsLoaded(
  page: import("@playwright/test").Page,
  selector: string,
): Promise<void> {
  const image = page.locator(selector);
  await expect(image).toBeVisible();
  await expect
    .poll(async () =>
      image.evaluate(
        (element) =>
          element instanceof HTMLImageElement &&
          element.complete &&
          element.naturalWidth > 0,
      ),
    )
    .toBe(true);
}

test("restaurateur gère les photos et le public suit", async ({ page }) => {
  page.on("dialog", (dialog) => dialog.accept());

  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await expect(
    page.getByRole("heading", { name: "Photos", exact: true }),
  ).toBeVisible();

  const upload = async (
    selector: string,
    endpoint: string,
    file: string,
  ): Promise<void> => {
    const response = page.waitForResponse(
      (candidate) =>
        candidate.url() === endpoint && candidate.request().method() === "POST",
    );

    await page.locator(selector).setInputFiles(file);

    expect((await response).status()).toBe(200);
  };

  // Couverture et logo.
  await upload(
    "#photo-cover",
    `${API_URL}/api/v1/restaurant/profile/cover`,
    COVER_FIXTURE,
  );
  await expect(page.locator("#restaurant-cover-preview")).toBeVisible();
  await expect(page.getByTestId("photo-notice")).toContainText(
    "Photo enregistrée",
  );

  await upload(
    "#photo-logo",
    `${API_URL}/api/v1/restaurant/profile/logo`,
    COVER_FIXTURE,
  );
  await expect(page.locator("#restaurant-logo-preview")).toBeVisible();

  // Photo du plat depuis l'éditeur de menu.
  await upload(
    `#dish-photo-${dishId}`,
    `${API_URL}/api/v1/restaurant/dishes/${dishId}/image`,
    DISH_FIXTURE,
  );
  await expect(page.locator(`#dish-photo-preview-${dishId}`)).toBeVisible();

  // La fiche publique charge les trois images réencodées par l'API.
  const publicResponse = await page.goto(`/fr/restaurants/${slug}`);
  expect(publicResponse?.status()).toBe(200);
  await imageIsLoaded(page, '[data-testid="restaurant-visual"] img');
  await imageIsLoaded(page, "#public-restaurant-logo");
  await imageIsLoaded(page, `#public-dish-photo-${dishId}`);
  await expect(page.getByText(dishName, { exact: true })).toBeVisible();

  // Retour dans l'espace restaurateur pour supprimer les trois photos.
  await page.goto("/fr/restaurateur");
  await expect(page.getByTestId("photo-delete-cover")).toBeVisible();

  const remove = async (
    selector: string,
    path: string,
  ): Promise<void> => {
    const response = page.waitForResponse(
      (candidate) =>
        candidate.url() === path && candidate.request().method() === "DELETE",
    );

    await page.getByTestId(selector).click();
    expect((await response).status()).toBe(200);
  };

  await remove(
    "photo-delete-cover",
    `${API_URL}/api/v1/restaurant/profile/cover`,
  );
  await expect(page.locator("#restaurant-cover-preview")).toHaveCount(0);

  await remove(
    "photo-delete-logo",
    `${API_URL}/api/v1/restaurant/profile/logo`,
  );
  await expect(page.locator("#restaurant-logo-preview")).toHaveCount(0);

  await remove(
    `dish-photo-delete-${dishId}`,
    `${API_URL}/api/v1/restaurant/dishes/${dishId}/image`,
  );
  await expect(page.locator(`#dish-photo-preview-${dishId}`)).toHaveCount(0);

  // Le public ne garde aucune des photos supprimées ; la photo de
  // démonstration de la couverture reste un repli, pas la photo téléversée.
  await page.goto(`/fr/restaurants/${slug}`);
  await imageIsLoaded(page, '[data-testid="restaurant-visual"] img');
  const coverSource = await page
    .locator('[data-testid="restaurant-visual"] img')
    .getAttribute("src");
  expect(coverSource ?? "").not.toContain("api%2Fv1%2Fmedia");
  await expect(page.locator("#public-restaurant-logo")).toHaveCount(0);
  await expect(page.locator(`#public-dish-photo-${dishId}`)).toHaveCount(0);
});
