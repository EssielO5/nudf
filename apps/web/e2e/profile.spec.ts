import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL, WEB_URL } from "./config";

/**
 * Parcours fiche et horaires du restaurateur (ticket #61).
 *
 * Le compte et la fiche approuvée sont posés en base par tinker pour garder le
 * scénario centré sur la modification et la vérification publique. Le
 * formulaire est piloté au clavier/souris comme un restaurateur, puis la page
 * publique est relue après enregistrement. La fixture est supprimée en fin de
 * test pour ne pas fausser les comptes des autres specs.
 */

const PASSWORD = "un-mot-de-passe-solide";

let email = "";
let slug = "";
let restaurantName = "";
let fixturePhone = "";

test.beforeAll(() => {
  const token = `${Date.now()}-${Math.random().toString(16).slice(2, 8)}`;
  email = `e2e-profile-${token}@example.test`;
  slug = `chez-profil-${token}`;
  restaurantName = `Chez Profil ${token}`;
  fixturePhone = `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;

  runApiTinker(
    `$user = new App\\Models\\User(); ` +
      `$user->forceFill(['name' => 'Awa Profil E2E', 'email' => ${JSON.stringify(email)}, 'phone' => ${JSON.stringify(fixturePhone)}, 'password' => ${JSON.stringify(PASSWORD)}, 'role' => 'restaurant', 'email_verified_at' => now()])->save(); ` +
      `$restaurant = new App\\Models\\Restaurant(); ` +
      `$restaurant->forceFill(['owner_id' => $user->id, 'name' => ${JSON.stringify(restaurantName)}, 'slug' => ${JSON.stringify(slug)}, 'description' => 'Fiche initiale.', 'phone' => ${JSON.stringify(fixturePhone)}, 'email' => ${JSON.stringify(email)}, 'address' => '1 rue Initiale', 'city' => 'Cotonou', 'country' => 'BJ', 'cuisine_type' => 'Cuisine E2E', 'price_range' => '2', 'opening_hours' => ['lundi' => ['open' => '11:00', 'close' => '23:00'], 'mardi' => ['open' => '11:00', 'close' => '23:00'], 'mercredi' => ['open' => '11:00', 'close' => '23:00'], 'jeudi' => ['open' => '11:00', 'close' => '23:00'], 'vendredi' => ['open' => '11:00', 'close' => '23:00'], 'samedi' => ['open' => '11:00', 'close' => '23:00'], 'dimanche' => ['open' => '12:00', 'close' => '22:00']], 'is_verified' => true, 'is_active' => true, 'onboarding_status' => 'approved'])->save(); ` +
      "echo 'profile fixture created';",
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
      "if ($user) { $ids = $user->restaurants()->pluck('id'); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('audit_events')->where('subject_type', 'restaurant')->whereIn('subject_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      "Illuminate\\Support\\Facades\\DB::table('analytics_events')->whereIn('restaurant_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::table('restaurant_daily_stats')->whereIn('restaurant_id', $ids)->delete(); " +
      "App\\Models\\Restaurant::withTrashed()->whereIn('id', $ids)->forceDelete(); " +
      "$user->delete(); } echo 'profile fixture cleaned';",
  );
});

test("restaurateur modifie sa fiche et ses horaires, le public les voit", async ({
  page,
}) => {
  const token = Math.random().toString(16).slice(2, 8);
  const newName = `Chez Profil Modifié ${token}`;
  const description = `Service continu ${token} <img src=x onerror="alert('xss-profile')">`;
  const address = "77 rue du Marché";
  const city = `Ville Profil ${token}`;
  const cuisine = `Cuisine Profil ${token}`;
  const phoneDigits = String(
    Math.floor(Math.random() * 100_000_000),
  ).padStart(8, "0");
  const newPhone = `+229 01 55 ${phoneDigits.slice(0, 2)} ${phoneDigits.slice(2, 4)} ${phoneDigits.slice(4, 6)}`;
  const storedPhone = newPhone.replace(/[\s().-]+/g, "");

  let dialogs = 0;
  page.on("dialog", async (dialog) => {
    dialogs += 1;
    await dialog.dismiss();
  });

  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await expect(
    page.getByRole("heading", { name: "Fiche et horaires" }),
  ).toBeVisible();

  // La fiche existante est préremplie : aucune donnée n'est perdue en arrivant.
  await expect(page.getByLabel("Nom du restaurant")).toHaveValue(restaurantName);
  await expect(page.getByLabel("Ouverture lundi")).toHaveValue("11:00");
  await expect(page.getByLabel("Fermeture lundi")).toHaveValue("23:00");

  await page.getByLabel("Nom du restaurant").fill(newName);
  await page.getByLabel("Description").fill(description);
  await page.getByLabel("Adresse", { exact: true }).fill(address);
  await page.getByLabel("Ville", { exact: true }).fill(city);
  await page.getByLabel("Type de cuisine").fill(cuisine);
  await page.getByLabel("Téléphone du restaurant").fill(newPhone);
  await page.getByLabel("Fourchette de prix").selectOption("3");

  await page.getByLabel("Ouverture lundi").fill("09:30");
  await page.getByLabel("Fermeture lundi").fill("21:00");

  // Mardi fermé toute la journée.
  await page.getByRole("checkbox", { name: "Mardi : Fermé" }).check();
  await expect(page.getByLabel("Ouverture mardi")).toBeDisabled();

  // Service du vendredi qui finit après minuit.
  await page.getByLabel("Ouverture vendredi").fill("18:00");
  await page.getByLabel("Fermeture vendredi").fill("01:30");

  const [saveResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/profile") &&
        response.request().method() === "PUT",
    ),
    page.getByRole("button", { name: "Enregistrer la fiche" }).click(),
  ]);
  expect(saveResponse.status()).toBe(200);

  await expect(page.getByTestId("profile-saved")).toContainText(
    "Les changements sont visibles sur votre fiche publique.",
  );
  expect(dialogs).toBe(0);

  // Recharger la page prouve que l'état enregistré est bien relu depuis l'API.
  await page.reload();
  await expect(page.getByLabel("Nom du restaurant")).toHaveValue(newName);
  await expect(page.getByLabel("Ouverture lundi")).toHaveValue("09:30");
  await expect(page.getByLabel("Fermeture lundi")).toHaveValue("21:00");
  await expect(page.getByRole("checkbox", { name: "Mardi : Fermé" })).toBeChecked();
  await expect(page.getByLabel("Fermeture vendredi")).toHaveValue("01:30");

  // La fiche publique reflète immédiatement la modification.
  const response = await page.goto(`/fr/restaurants/${slug}`);
  expect(response?.status()).toBe(200);
  await expect(
    page.getByRole("heading", { level: 1, name: newName }),
  ).toBeVisible();
  await expect(page.getByText(description, { exact: true })).toBeVisible();
  await expect(
    page.getByText(`${address}, ${city}`, { exact: true }),
  ).toBeVisible();
  await expect(page.getByText(storedPhone, { exact: true })).toBeVisible();
  await expect(page.getByText("09:30 - 21:00", { exact: true })).toBeVisible();
  await expect(page.getByText("18:00 - 01:30", { exact: true })).toBeVisible();

  const mardiRow = page.locator("dl > div").filter({ hasText: "mardi" });
  await expect(mardiRow.locator("dd")).toHaveText("-");
  expect(dialogs).toBe(0);
});

test("restaurateur repositionne son restaurant et la découverte par distance suit", async ({
  page,
  request,
}) => {
  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  const current = page.getByTestId("profile-location-current");
  await expect(current).toContainText("Aucune position enregistrée.");

  // Géolocalisation refusée (simulée : Chromium laisse sinon la demande en
  // attente) : message clair, la fiche reste enregistrable.
  await page.evaluate(() => {
    const geolocation = navigator.geolocation;
    const original = geolocation.getCurrentPosition.bind(geolocation);

    (window as unknown as { restoreGeolocation: () => void }).restoreGeolocation =
      () => {
        geolocation.getCurrentPosition = original;
      };
    geolocation.getCurrentPosition = (_success, failure) => {
      failure?.({ code: 1, message: "denied" } as GeolocationPositionError);
    };
  });
  await page
    .getByRole("button", { name: "Utiliser la position actuelle" })
    .click();
  await expect(
    page.getByText(/Position indisponible\. Autorisez la géolocalisation/),
  ).toBeVisible();

  // Position accordée : le restaurant se place près de Porto-Novo.
  await page.evaluate(() =>
    (
      window as unknown as { restoreGeolocation: () => void }
    ).restoreGeolocation(),
  );
  await page.context().grantPermissions(["geolocation"]);
  await page.context().setGeolocation({ latitude: 6.4969, longitude: 2.6289 });
  await page
    .getByRole("button", { name: "Utiliser la position actuelle" })
    .click();
  await expect(current).toContainText("6.4969, 2.6289");

  const [saveResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/profile") &&
        response.request().method() === "PUT",
    ),
    page.getByRole("button", { name: "Enregistrer la fiche" }).click(),
  ]);
  expect(saveResponse.status()).toBe(200);
  await expect(page.getByTestId("profile-saved")).toBeVisible();

  // Rechargée depuis l'API : la position est préremplie.
  await page.reload();
  await expect(page.getByTestId("profile-location-current")).toContainText(
    "6.4969, 2.6289",
  );

  const nearby = async (lat: number, lng: number): Promise<boolean> => {
    const response = await request.get(
      `${API_URL}/api/v1/restaurants?lat=${lat}&lng=${lng}&radius=500&per_page=100`,
    );
    expect(response.status()).toBe(200);
    const body = (await response.json()) as { data: { slug: string }[] };

    return body.data.some((restaurant) => restaurant.slug === slug);
  };

  expect(await nearby(6.4969, 2.6289)).toBe(true);
  expect(await nearby(6.3654, 2.4357)).toBe(false);

  // Retirer la position la efface côté serveur.
  await page.getByRole("button", { name: "Retirer" }).click();
  await page.getByRole("button", { name: "Enregistrer la fiche" }).click();
  await expect(page.getByTestId("profile-saved")).toBeVisible();
  await page.reload();
  await expect(page.getByTestId("profile-location-current")).toContainText(
    "Aucune position enregistrée.",
  );
  expect(await nearby(6.4969, 2.6289)).toBe(false);
});

test("une mise à jour de profil sans jeton CSRF est refusée", async ({
  request,
}) => {
  const response = await request.put(`${API_URL}/api/v1/restaurant/profile`, {
    data: { name: "Tentative sans CSRF" },
    headers: { Origin: WEB_URL, Accept: "application/json" },
  });

  expect(response.status()).toBe(419);
});
