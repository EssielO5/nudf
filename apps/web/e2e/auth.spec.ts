import { expect, test } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { API_URL, WEB_URL } from "./config";
import { verificationLinkFor } from "./mailhog";

/**
 * Parcours d'authentification restaurateur (ticket #59).
 *
 * Prérequis : Postgres + API + Mailhog dans Docker, web sur :3000
 * (`next start`). L'email de vérification est lu dans Mailhog : le scénario
 * utilise le vrai lien signé, jamais une URL fabriquée.
 */

const PASSWORD = "un-mot-de-passe-solide";
const ADMIN_EMAIL = "admin@demo.nudutin.test";

function uniqueEmail(): string {
  return `e2e-auth-${Date.now()}-${Math.random().toString(16).slice(2)}@example.test`;
}

function uniquePhone(): string {
  return `+22901${String(Math.floor(Math.random() * 100_000_000)).padStart(8, "0")}`;
}

test.beforeEach(() => {
  // Quotas auth (10/min) et lectures publiques partagés entre les tests.
  clearApiCache();
});

test("inscription, vérification simulée, connexion, déconnexion", async ({
  page,
}) => {
  const email = uniqueEmail();
  const phone = uniquePhone();

  await page.goto("/fr/auth/register");
  await page.getByLabel("Nom du responsable").fill("Awa E2E");
  await page.getByLabel("Adresse e-mail").fill(email);
  await page.getByLabel("Téléphone").fill(phone);
  await page.getByLabel("Mot de passe", { exact: true }).fill(PASSWORD);
  await page.getByLabel("Confirmer le mot de passe").fill(PASSWORD);
  const [registerResponse] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.url().includes("/api/v1/auth/register") &&
        response.request().method() === "POST",
    ),
    page.getByRole("button", { name: "Créer mon compte" }).click(),
  ]);
  expect(registerResponse.status()).toBe(201);

  await expect(page).toHaveURL(/\/fr\/auth\/verify-email/);
  await expect(
    page.getByRole("heading", { name: "Vérifiez votre e-mail" }),
  ).toBeVisible();
  await expect(page.getByText(email)).toBeVisible();

  const verificationLink = await verificationLinkFor(email);
  await page.goto(verificationLink);

  await expect(page).toHaveURL(/\/fr\/auth\/verify-email\?status=verified/);
  await expect(
    page.getByRole("heading", { name: "Adresse vérifiée" }),
  ).toBeVisible();

  await page.getByRole("link", { name: "Continuer" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await expect(page.getByText(email)).toBeVisible();

  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await expect(page).toHaveURL(/\/fr\/auth\/login/);

  // La connexion par téléphone utilise le même mot de passe.
  await page.getByLabel("Email ou téléphone").fill(phone);
  await page.getByLabel("Mot de passe").fill(PASSWORD);
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(page).toHaveURL(/\/fr\/restaurateur/);
  await expect(page.getByText(email)).toBeVisible();
});

test("un compte inconnu et un mauvais mot de passe donnent le même message", async ({
  page,
}) => {
  await page.goto("/fr/auth/login");

  await page.getByLabel("Email ou téléphone").fill(uniqueEmail());
  await page.getByLabel("Mot de passe").fill("mauvais-mot-de-passe");
  await page.getByRole("button", { name: "Se connecter" }).click();

  const authError = page.getByTestId("auth-error");
  await expect(authError).toHaveText("Identifiants incorrects.");

  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("mauvais-mot-de-passe");
  await page.getByRole("button", { name: "Se connecter" }).click();

  await expect(authError).toHaveText("Identifiants incorrects.");
  await expect(authError).toHaveCount(1);
});

test("une écriture stateful sans jeton CSRF est refusée", async ({
  request,
}) => {
  const response = await request.post(`${API_URL}/api/v1/auth/login`, {
    data: { identifier: ADMIN_EMAIL, password: "password" },
    headers: { Origin: WEB_URL, Accept: "application/json" },
  });

  expect(response.status()).toBe(419);
});

test("les formulaires se pilotent au clavier", async ({ page }) => {
  await page.goto("/fr/auth/login");

  await page.getByLabel("Email ou téléphone").focus();
  await expect(page.getByLabel("Email ou téléphone")).toBeFocused();

  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Mot de passe")).toBeFocused();

  await page.keyboard.press("Tab");
  await expect(
    page.getByRole("button", { name: "Se connecter" }),
  ).toBeFocused();

  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.keyboard.press("Enter");

  await expect(page).toHaveURL(/\/fr\/restaurateur/);
});

test("le formulaire d'inscription expose des labels et un ordre clavier stable", async ({
  page,
}) => {
  await page.goto("/fr/auth/register");

  await page.getByLabel("Nom du responsable").focus();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Adresse e-mail")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Téléphone")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Mot de passe", { exact: true })).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Confirmer le mot de passe")).toBeFocused();
});

test("les formulaires mot de passe oublié et réinitialisation se pilotent au clavier", async ({
  page,
}) => {
  await page.goto("/fr/auth/forgot-password");
  await page.getByLabel("Adresse e-mail").focus();
  await page.keyboard.press("Tab");
  await expect(
    page.getByRole("button", { name: "Envoyer le lien" }),
  ).toBeFocused();

  await page.goto(
    "/fr/auth/reset-password?token=test&email=test%40example.test",
  );
  await page.getByLabel("Adresse e-mail").focus();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Mot de passe", { exact: true })).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(page.getByLabel("Confirmer le mot de passe")).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(
    page.getByRole("button", { name: "Enregistrer le mot de passe" }),
  ).toBeFocused();
});

test("les écrans d'authentification restent utilisables en mobile 360", async ({
  page,
}) => {
  await page.setViewportSize({ width: 360, height: 800 });

  for (const path of [
    "/fr/auth/login",
    "/fr/auth/register",
    "/fr/auth/forgot-password",
    "/fr/auth/reset-password?token=test&email=test%40example.test",
    "/fr/auth/verify-email",
  ]) {
    await page.goto(path);

    const overflow = await page.evaluate(
      () =>
        document.documentElement.scrollWidth -
        document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
    await expect(page.locator("main").first()).toBeVisible();
  }

  await page.goto("/fr/auth/login");
  const submit = page.getByRole("button", { name: "Se connecter" });
  const box = await submit.boundingBox();
  expect(box?.height ?? 0).toBeGreaterThanOrEqual(44);
});
