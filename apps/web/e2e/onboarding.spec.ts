import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { verificationLinkFor } from "./mailhog";

/**
 * Parcours d'onboarding restaurateur et de validation admin (ticket #60).
 *
 * Prérequis : Postgres + API + Mailhog dans Docker, web sur :3000
 * (`next start`). Le scénario utilise le vrai lien de vérification lu dans
 * Mailhog, puis le vrai back-office admin.
 */

const PASSWORD = "un-mot-de-passe-solide";
const ADMIN_EMAIL = "admin@demo.nudutin.test";

function uniqueEmail(): string {
  return `e2e-onboarding-${Date.now()}-${Math.random().toString(16).slice(2)}@example.test`;
}

function uniquePhone(): string {
  return `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;
}

test.beforeEach(() => {
  // Quotas auth et lectures publiques partagés entre les tests.
  clearApiCache();
});

/**
 * Nettoyage du jeu créé : une fiche approuvée resterait publique et ferait
 * échouer le test sitemap, qui compare la liste active au XML. Le scénario
 * vérifie donc la fiche publique, puis supprime sa fixture en fin de test.
 */
let createdEmail = "";

test.afterAll(() => {
  if (createdEmail === "") {
    return;
  }

  const email = JSON.stringify(createdEmail);

  runApiTinker(
    `$user = App\\Models\\User::where('email', ${email})->first(); ` +
      "if ($user) { $ids = $user->restaurants()->pluck('id'); " +
      "Illuminate\\Support\\Facades\\DB::table('analytics_events')->whereIn('restaurant_id', $ids)->delete(); " +
      "Illuminate\\Support\\Facades\\DB::table('restaurant_daily_stats')->whereIn('restaurant_id', $ids)->delete(); " +
      "App\\Models\\Restaurant::withTrashed()->whereIn('id', $ids)->forceDelete(); " +
      "$user->delete(); } echo 'onboarding fixture cleaned';",
  );
});

test("restaurateur soumet, admin approuve, visiteur voit la fiche", async ({
  page,
}) => {
  const token = Math.random().toString(16).slice(2, 8);
  const email = uniqueEmail();
  createdEmail = email;
  const phone = uniquePhone();
  const restaurantName = `Chez E2E ${token}`;
  const city = `Ville E2E ${token}`;
  const cuisine = `Cuisine E2E ${token}`;
  const description = `Menu de test ${token} <img src=x onerror="alert('xss-desc')">`;
  const reason = `Refus de test ${token} <img src=x onerror="alert('xss-reason')">`;

  let dialogs = 0;
  page.on("dialog", async (dialog) => {
    dialogs += 1;
    await dialog.dismiss();
  });

  // 1. Inscription et vérification de l'email.
  await page.goto("/fr/auth/register");
  await page.getByLabel("Nom du responsable").fill("Awa Onboarding E2E");
  await page.getByLabel("Adresse e-mail").fill(email);
  await page.getByLabel("Téléphone").fill(phone);
  await page.getByLabel("Mot de passe", { exact: true }).fill(PASSWORD);
  await page.getByLabel("Confirmer le mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Créer mon compte" }).click();

  await expect(page).toHaveURL(/\/fr\/auth\/verify-email/);

  const verificationLink = await verificationLinkFor(email);
  await page.goto(verificationLink);
  await expect(page).toHaveURL(/\/fr\/auth\/verify-email\?status=verified/);
  await page.getByRole("link", { name: "Continuer" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  // 2. Soumission de la fiche en attente.
  await page.getByLabel("Nom du restaurant").fill(restaurantName);
  await page.getByLabel("Description").fill(description);
  await page.getByLabel("Téléphone du restaurant").fill(phone);
  await page.getByLabel("E-mail de contact").fill(email);
  await page.getByLabel("Adresse", { exact: true }).fill("12 rue des Palmiers");
  await page.getByLabel("Ville", { exact: true }).fill(city);
  await page.getByLabel("Type de cuisine").fill(cuisine);
  await page.getByLabel("Fourchette de prix").selectOption("2");

  const [submitResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/restaurant/onboarding") &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Soumettre mon restaurant" }).click(),
  ]);
  expect(submitResponse.status()).toBe(201);

  const statusPanel = page.getByTestId("onboarding-status");
  await expect(statusPanel).toHaveAttribute("data-status", "pending");
  await expect(
    statusPanel.getByText("En attente de validation", { exact: true }),
  ).toBeVisible();

  // 3. Passage au back-office admin.
  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await expect(page).toHaveURL(/\/fr\/auth\/login/);

  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await page.getByRole("link", { name: "Ouvrir l'espace admin" }).click();
  await expect(page).toHaveURL(/\/fr\/admin\/restaurants/);
  await expect(
    page.getByRole("heading", { name: "Validation des restaurants" }),
  ).toBeVisible();

  const card = page
    .getByTestId("admin-restaurant")
    .filter({ hasText: restaurantName });

  await expect(card).toBeVisible();
  await expect(card).toContainText(city);
  await expect(card).toContainText(email);
  await expect(card.getByText(description, { exact: true })).toBeVisible();
  expect(dialogs).toBe(0);

  // 4. Refus motivé, visible par l'admin puis par le restaurateur.
  await card.getByRole("button", { name: "Refuser" }).click();
  await page.getByLabel("Motif du refus").fill(reason);
  const [rejectResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        /\/api\/v1\/admin\/restaurants\/\d+\/reject$/.test(response.url()) &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Confirmer le refus" }).click(),
  ]);
  expect(rejectResponse.status()).toBe(200);

  await page.getByRole("button", { name: "Tous" }).click();
  const rejectedCard = page
    .getByTestId("admin-restaurant")
    .filter({ hasText: restaurantName });
  await expect(rejectedCard.getByText(reason)).toBeVisible();
  expect(dialogs).toBe(0);

  // 5. Le restaurateur voit le motif, rendu en texte.
  await page.goto("/fr/restaurateur");
  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await expect(page).toHaveURL(/\/fr\/auth\/login/);
  await page.getByLabel("Email ou téléphone").fill(email);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  const rejectedPanel = page.getByTestId("onboarding-status");
  await expect(rejectedPanel).toHaveAttribute("data-status", "rejected");
  await expect(rejectedPanel.getByText(reason, { exact: true })).toBeVisible();
  expect(dialogs).toBe(0);

  // 6. Retour admin : une fiche refusée reste approuvable (ADR-027).
  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await expect(page).toHaveURL(/\/fr\/auth\/login/);
  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await page.getByRole("link", { name: "Ouvrir l'espace admin" }).click();
  await expect(page).toHaveURL(/\/fr\/admin\/restaurants/);

  await page.getByRole("button", { name: "Tous" }).click();
  await expect(rejectedCard).toBeVisible();
  await expect(rejectedCard.getByText(reason)).toBeVisible();

  // 7. Approbation admin.
  const [approveResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        /\/api\/v1\/admin\/restaurants\/\d+\/approve$/.test(response.url()) &&
        response.request().method() === "POST",
    ),
    rejectedCard.getByRole("button", { name: "Approuver" }).click(),
  ]);
  expect(approveResponse.status()).toBe(200);

  await expect(
    page.getByText(`Fiche publiée : ${restaurantName}.`, { exact: true }),
  ).toBeVisible();

  const publicLink = page
    .getByRole("status")
    .getByRole("link", { name: "Voir la fiche publique" });
  const publicPath = await publicLink.getAttribute("href");
  expect(publicPath).toMatch(/^\/fr\/restaurants\/[a-z0-9-]+$/);

  // 8. Visiteur : la fiche est publique, la description est rendue en texte.
  const response = await page.goto(publicPath ?? "");
  expect(response?.status()).toBe(200);
  await expect(
    page.getByRole("heading", { level: 1, name: restaurantName }),
  ).toBeVisible();
  await expect(page.getByText(description, { exact: true })).toBeVisible();
  expect(dialogs).toBe(0);
});
