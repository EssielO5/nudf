import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Panier et commande invité (ticket #72, ADR-028).
 *
 * Parcours navigateur réel : ajout depuis le menu, persistance locale,
 * changement de restaurant confirmé, checkout sans compte en cash,
 * confirmation avec référence, panier vidé et suivi par référence +
 * téléphone. Les tests clavier couvrent l'ajout, les quantités, le retrait et
 * la boîte de dialogue de changement de restaurant.
 */

const BENIN = "le-palais-beninois";
const PASTA = "pasta-paradise";
const BENIN_DISH = "Pâte + sauce arachide";
const PASTA_DISH = "Pizza margherita";

const CUSTOMER_NAME = "E2E Panier Invité";
const CUSTOMER_PHONE = "+229 90 00 00 01";

test.describe.configure({ mode: "serial" });

test.beforeEach(() => {
  clearApiCache();
});

test.afterAll(() => {
  // Retire uniquement les commandes du scénario local. Les événements
  // d'audit restent la trace de l'action, ils ne sont jamais supprimés ici.
  runApiTinker(
    "DB::table('orders')->where('customer_name', 'like', 'E2E Panier%')->delete();",
  );
});

test("panier : ajout, persistance, quantité, retrait et changement de restaurant", async ({
  page,
}) => {
  await page.goto(`/fr/restaurants/${BENIN}`);
  await page
    .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
    .click();

  const cartOne = page.getByRole("link", { name: "Panier, 1 article(s)" });
  await expect(cartOne).toBeVisible();
  await cartOne.click();

  await expect(page).toHaveURL(/\/fr\/panier$/);
  await expect(
    page.getByRole("heading", { name: "Votre panier" }),
  ).toBeVisible();
  await expect(page.getByText(BENIN_DISH, { exact: true })).toBeVisible();

  // La quantité se modifie et survit au rechargement.
  await page
    .getByRole("button", { name: `Augmenter la quantité de ${BENIN_DISH}` })
    .click();
  const quantityGroup = page.getByRole("group", {
    name: `Quantité de ${BENIN_DISH}`,
  });
  await expect(quantityGroup.getByText("2")).toBeVisible();

  await page.reload();
  await expect(page.getByText(BENIN_DISH, { exact: true })).toBeVisible();
  await expect(
    page
      .getByRole("group", { name: `Quantité de ${BENIN_DISH}` })
      .getByText("2"),
  ).toBeVisible();

  // L'ajout d'un plat d'un autre restaurant demande une confirmation.
  await page.goto(`/fr/restaurants/${PASTA}`);
  await page
    .getByRole("button", { name: `Ajouter ${PASTA_DISH} au panier` })
    .click();

  const dialog = page.getByRole("dialog", { name: "Changer de restaurant ?" });
  await expect(dialog).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Vider le panier et ajouter" }),
  ).toBeFocused();
  await page
    .getByRole("button", { name: "Vider le panier et ajouter" })
    .click();

  const cartOnePasta = page.getByRole("link", { name: "Panier, 1 article(s)" });
  await cartOnePasta.click();
  await expect(page.getByText(PASTA_DISH, { exact: true })).toBeVisible();
  await expect(
    page.getByText(BENIN_DISH, { exact: true }),
  ).toHaveCount(0);

  // Retirer la dernière ligne vide le panier.
  await page.getByRole("button", { name: "Retirer" }).click();
  await expect(
    page.getByRole("heading", { name: "Votre panier est vide" }),
  ).toBeVisible();
  await expect(page.getByRole("link", { name: "Panier" })).toBeVisible();
});

test("checkout invité en livraison, confirmation et suivi", async ({ page }) => {
  await page.goto(`/fr/restaurants/${BENIN}`);
  await page
    .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  await expect(
    page.getByRole("heading", { name: "Finaliser la commande" }),
  ).toBeVisible();

  await page.getByLabel("Votre nom").fill(CUSTOMER_NAME);
  await page.getByLabel("Votre téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("radio", { name: /Livraison restaurant/ }).check();
  await page
    .getByLabel("Adresse de livraison")
    .fill("12 rue des Palmiers, Cotonou");
  await page.getByLabel("Note (facultative)").fill("Sans piment, merci.");

  // Le checkout propose les deux moyens du MVP, cash sélectionné par défaut.
  await expect(
    page.getByRole("radio", { name: /Espèces à la remise/ }),
  ).toBeChecked();
  await expect(
    page.getByRole("radio", { name: /Mobile Money/ }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Payer maintenant" }),
  ).toHaveCount(0);

  await page.getByRole("button", { name: "Confirmer la commande" }).click();

  await expect(page).toHaveURL(/\/fr\/commandes\/NUD-\d{8}-[A-Z0-9]{10}$/);
  await expect(
    page.getByRole("heading", { name: "Commande confirmée" }),
  ).toBeVisible();

  const reference = await page.getByTestId("order-reference").innerText();
  expect(reference).toMatch(/^NUD-\d{8}-[A-Z0-9]{10}$/);
  await expect(page.getByText(BENIN_DISH, { exact: true })).toBeVisible();
  await expect(page.getByText("12 rue des Palmiers, Cotonou")).toBeVisible();
  await expect(page.getByText("Sans piment, merci.")).toBeVisible();
  await expect(page.getByText("En attente du restaurant")).toBeVisible();

  // Le panier est vidé après la commande.
  await page.getByRole("link", { name: "Panier" }).click();
  await expect(
    page.getByRole("heading", { name: "Votre panier est vide" }),
  ).toBeVisible();

  // Le suivi exige la référence et le téléphone, et retrouve la commande.
  await page.goto(`/fr/suivi?reference=${encodeURIComponent(reference)}`);
  await page.getByLabel("Téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("button", { name: "Suivre ma commande" }).click();

  await expect(page.getByTestId("order-reference")).toHaveText(reference);
  await expect(page.getByText(BENIN_DISH, { exact: true })).toBeVisible();
  await expect(page.getByText("En attente du restaurant")).toBeVisible();
});

test("clavier : ajout, quantité, retrait et dialogue de changement", async ({
  page,
}) => {
  await page.goto(`/fr/restaurants/${BENIN}`);

  const addButton = page.getByRole("button", {
    name: `Ajouter ${BENIN_DISH} au panier`,
  });
  await addButton.focus();
  await expect(addButton).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(
    page.getByRole("link", { name: "Panier, 1 article(s)" }),
  ).toBeVisible();

  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await expect(page).toHaveURL(/\/fr\/panier$/);
  await expect(
    page.getByRole("heading", { name: "Votre panier" }),
  ).toBeVisible();
  await expect(page.getByText(BENIN_DISH, { exact: true })).toBeVisible();

  const increase = page.getByRole("button", {
    name: `Augmenter la quantité de ${BENIN_DISH}`,
  });
  await expect(increase).toBeVisible();
  await increase.focus();
  await expect(increase).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(
    page
      .getByRole("group", { name: `Quantité de ${BENIN_DISH}` })
      .getByText("2"),
  ).toBeVisible();

  const remove = page.getByRole("button", { name: "Retirer" });
  await remove.focus();
  await expect(remove).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(
    page.getByRole("heading", { name: "Votre panier est vide" }),
  ).toBeVisible();

  // Dialogue de changement de restaurant : focus initial et sortie Escape.
  await page.goto(`/fr/restaurants/${BENIN}`);
  await page
    .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
    .click();
  await page.goto(`/fr/restaurants/${PASTA}`);
  const pastaAdd = page.getByRole("button", {
    name: `Ajouter ${PASTA_DISH} au panier`,
  });
  await pastaAdd.focus();
  await page.keyboard.press("Enter");

  await expect(
    page.getByRole("dialog", { name: "Changer de restaurant ?" }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Garder mon panier" }),
  ).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(
    page.getByRole("dialog", { name: "Changer de restaurant ?" }),
  ).toHaveCount(0);
});

test("clavier : saisie du checkout et validation avec Entrée", async ({ page }) => {
  await page.goto(`/fr/restaurants/${BENIN}`);
  await page
    .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  const name = page.getByLabel("Votre nom");
  const phone = page.getByLabel("Votre téléphone");

  await name.focus();
  await page.keyboard.type("E2E Panier Clavier");
  await page.keyboard.press("Tab");
  await expect(phone).toBeFocused();
  await page.keyboard.type("+229 90 00 00 02");

  const pickup = page.getByRole("radio", { name: /Retrait sur place/ });
  await pickup.focus();
  await expect(pickup).toBeFocused();
  await expect(pickup).toBeChecked();

  const submit = page.getByRole("button", { name: "Confirmer la commande" });
  await submit.focus();
  await expect(submit).toBeFocused();
  await page.keyboard.press("Enter");

  await expect(page).toHaveURL(/\/fr\/commandes\/NUD-\d{8}-[A-Z0-9]{10}$/);
  await expect(
    page.getByRole("heading", { name: "Commande confirmée" }),
  ).toBeVisible();
  await expect(page.getByText("En attente du restaurant")).toBeVisible();
});

test("XSS : le nom et la note restent du texte", async ({ page }) => {
  let dialogOpened = false;
  page.on("dialog", async (dialog) => {
    dialogOpened = true;
    await dialog.dismiss();
  });

  const xssName = 'E2E Panier XSS <img src=x onerror="window.__xss=1">';
  const xssNote = "<script>window.__xss=1</script>";

  await page.goto(`/fr/restaurants/${BENIN}`);
  await page
    .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
    .click();
  await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
  await page.getByRole("link", { name: "Passer commande" }).click();

  await page.getByLabel("Votre nom").fill(xssName);
  await page.getByLabel("Votre téléphone").fill("+229 90 00 00 03");
  await page.getByLabel("Note (facultative)").fill(xssNote);
  await page.getByRole("button", { name: "Confirmer la commande" }).click();

  await expect(
    page.getByRole("heading", { name: "Commande confirmée" }),
  ).toBeVisible();
  await expect(page.getByText(xssName).first()).toBeVisible();
  await expect(page.getByText(xssNote).first()).toBeVisible();

  const executed = await page.evaluate(
    () => (window as unknown as { __xss?: number }).__xss,
  );
  expect(executed).toBeUndefined();
  expect(dialogOpened).toBe(false);
});
