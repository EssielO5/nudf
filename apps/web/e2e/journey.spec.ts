import { expect, test } from "@playwright/test";

/**
 * Parcours visiteur Phase 1 : accueil → géoloc → liste triée → fiche → menu.
 * Prérequis : API (seed 12 restos) + `next start` sur :3000.
 */
test("parcours complet : accueil → géoloc → liste → fiche → menu", async ({
  page,
}) => {
  await page.goto("/fr");
  await page.getByRole("button", { name: /proximité/i }).click();

  await expect(page).toHaveURL(/\/fr\/restaurants\?lat=.*&lng=.*/);
  await expect(page.getByText("10 restaurants trouvés")).toBeVisible();

  await page.getByRole("link", { name: /Le Palais Béninois/ }).click();
  await expect(page).toHaveURL(
    /\/fr\/restaurants\/le-palais-beninois/,
  );

  await expect(
    page.getByRole("heading", { name: "Menu" }),
  ).toBeVisible();
  await expect(page.getByText("Pâte + sauce arachide")).toBeVisible();
  await expect(page.getByText(/FCFA/).first()).toBeVisible();
  await expect(page.getByText(/Vérifié il y a \d+ jour/)).toBeVisible();
  await expect(page.getByText("+22921300000")).toBeVisible();

  const [clickRequest] = await Promise.all([
    page.waitForRequest(
      (request) =>
        request.url().includes("/click") && request.method() === "POST",
    ),
    page.getByRole("link", { name: "+22921300000" }).click(),
  ]);
  expect(clickRequest.postDataJSON()).toEqual({ target: "phone" });
  const clickResponse = await clickRequest.response();
  expect(clickResponse?.status()).toBe(200);
});

test("fallback ville sans géolocalisation", async ({ page }) => {
  await page.goto("/fr");
  await page.getByPlaceholder("Ex. Cotonou").fill("Ouidah");
  await page.getByRole("button", { name: "Rechercher" }).click();

  await expect(page).toHaveURL(/city=Ouidah/);
  await expect(page.getByText("Chez Maman Bénin")).toBeVisible();
});
