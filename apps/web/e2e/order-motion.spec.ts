import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL } from "./config";

/**
 * Animations et finition du parcours (ticket #76).
 *
 * Les animations restent côté web : retour d'ajout non bloquant, panier qui
 * se pose, étapes de checkout lisibles, référence et statut mis en valeur,
 * rail de suivi qui bat au changement de statut. Le mouvement réduit et les
 * contenus longs ou HTML sont vérifiés en négatif.
 */

const BENIN = "le-palais-beninois";
const BENIN_DISH = "Pâte + sauce arachide";
const CUSTOMER_PHONE = "+229 90 00 00 76";

interface Fixture {
  restaurantId: number;
  dishId: number;
}

let fixture: Fixture;
let orderCount = 0;

interface MenuResponse {
  categories: Array<{
    dishes: Array<{ id: number; name: string; is_available: boolean }>;
  }>;
}

test.beforeAll(async ({ request }) => {
  const detail = await request.get(`${API_URL}/api/v1/restaurants/${BENIN}`);
  expect(detail.status()).toBe(200);
  const restaurant = (await detail.json()).restaurant as { id: number };

  const menuResponse = await request.get(
    `${API_URL}/api/v1/restaurants/${BENIN}/menu`,
  );
  expect(menuResponse.status()).toBe(200);
  const menu = (await menuResponse.json()) as MenuResponse;
  const dish = menu.categories
    .flatMap((category) => category.dishes)
    .find((entry) => entry.name === BENIN_DISH && entry.is_available);

  if (dish === undefined) {
    throw new Error(`Plat de démonstration introuvable : ${BENIN_DISH}`);
  }

  fixture = { restaurantId: restaurant.id, dishId: dish.id };
});

test.afterAll(() => {
  runApiTinker(
    "DB::table('orders')->where('customer_name', 'like', 'E2E Motion%')->delete();",
  );
});

test.beforeEach(() => {
  clearApiCache();
});

interface OrderOverrides {
  customer_name?: string;
  fulfillment_type?: "pickup" | "restaurant_delivery";
  delivery_address?: string | null;
  delivery_notes?: string | null;
}

async function createOrder(
  request: import("@playwright/test").APIRequestContext,
  overrides: OrderOverrides = {},
): Promise<string> {
  orderCount += 1;

  const response = await request.post(`${API_URL}/api/v1/orders`, {
    data: {
      restaurant_id: fixture.restaurantId,
      fulfillment_type: "pickup",
      customer_name: "E2E Motion Parcours",
      customer_phone: CUSTOMER_PHONE,
      delivery_address: null,
      delivery_notes: null,
      payment_method: "cash",
      idempotency_key: `e2e-motion-${Date.now()}-${orderCount}`,
      items: [{ dish_id: fixture.dishId, quantity: 1 }],
      ...overrides,
    },
    headers: { Accept: "application/json" },
  });

  expect(response.status()).toBe(201);

  return (await response.json()).order.reference as string;
}

async function trackInBrowser(
  page: import("@playwright/test").Page,
  reference: string,
): Promise<void> {
  await page.goto(`/fr/suivi?reference=${encodeURIComponent(reference)}`);
  await page.getByLabel("Téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("button", { name: "Suivre ma commande" }).click();
  await expect(page.getByTestId("order-reference")).toHaveText(reference);
}

test("retour d'ajout, panier, checkout, confirmation et suivi animés", async ({
  page,
}) => {
  await page.goto(`/fr/restaurants/${BENIN}`);

  const dishItem = page.locator("li").filter({ hasText: BENIN_DISH });
  await page
    .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
    .click();

  const feedback = page.getByTestId("cart-added-feedback");
  await expect(feedback).toBeVisible();
  await expect(feedback).toHaveText("Ajouté au panier");
  expect(
    await feedback.evaluate((element) => getComputedStyle(element).animationName),
  ).not.toBe("none");
  expect(
    await feedback.evaluate((element) => getComputedStyle(element).pointerEvents),
  ).toBe("none");

  // Le repère ne bloque ni la quantité ni le focus : le panier se met à jour.
  await expect(dishItem.getByRole("status")).toHaveText(
    `${BENIN_DISH} ajouté au panier.`,
  );
  await page
    .getByRole("button", { name: `Augmenter la quantité de ${BENIN_DISH}` })
    .click();
  const quantityGroup = page.getByRole("group", {
    name: `Quantité de ${BENIN_DISH}`,
  });
  await expect(quantityGroup.getByText("2")).toBeVisible();
  await expect(quantityGroup.locator('[aria-live="polite"]')).toHaveText("2");
  await expect(page.getByTestId("cart-count")).toHaveText("2");

  await page.getByRole("link", { name: "Panier, 2 article(s)" }).click();
  const cartContent = page.getByTestId("cart-content");
  await expect(cartContent).toBeVisible();
  expect(
    await cartContent.evaluate((element) => getComputedStyle(element).animationName),
  ).not.toBe("none");

  await page.getByRole("link", { name: "Passer commande" }).click();
  await expect(
    page.getByRole("heading", { name: "Finaliser la commande" }),
  ).toBeVisible();

  await page.getByRole("radio", { name: /Livraison restaurant/ }).check();
  const addressStep = page.getByTestId("checkout-address-step");
  await expect(addressStep).toBeVisible();
  expect(
    await addressStep.evaluate((element) => getComputedStyle(element).animationName),
  ).not.toBe("none");

  await page.getByLabel("Votre nom").fill("E2E Motion Parcours");
  await page.getByLabel("Votre téléphone").fill(CUSTOMER_PHONE);
  await page
    .getByLabel("Adresse de livraison")
    .fill("12 rue des Palmiers, Cotonou");
  await page.getByRole("button", { name: "Confirmer la commande" }).click();

  await expect(page).toHaveURL(/\/fr\/commandes\/NUD-\d{8}-[A-Z0-9]{10}$/);
  const reference = await page.getByTestId("order-reference").innerText();
  expect(reference).toMatch(/^NUD-\d{8}-[A-Z0-9]{10}$/);
  await expect(page.getByTestId("order-status")).toHaveText(
    "En attente du restaurant",
  );

  // #81 : aucune PII de commande dans le stockage de l'onglet.
  const stored = await page.evaluate(() =>
    JSON.stringify(Object.entries({ ...window.sessionStorage })),
  );
  expect(stored).not.toContain("E2E Motion Parcours");
  expect(stored).not.toContain("Palmiers");
  expect(stored).not.toContain("nudf.last-order.v1");
  expect(stored).toContain(reference);

  const summary = page.getByTestId("confirmation-summary");
  expect(
    await summary.evaluate((element) => getComputedStyle(element).animationName),
  ).not.toBe("none");

  const rail = page.getByTestId("order-status-rail");
  await expect(rail).toBeVisible();
  await expect(rail.locator('[data-step-state="current"]')).toContainText(
    "En attente",
  );
  await expect(rail.locator('[data-step-state="current"]')).toHaveAttribute(
    "aria-current",
    "step",
  );

  // La référence reste copiable au clavier, jamais interprétée comme du HTML.
  // L'API asynchrone est le chemin normal, autorisé par la Permissions-Policy.
  await page.evaluate(() => {
    const target = window as unknown as {
      __copiedReference?: string;
      __copyPath?: string;
    };
    const native = navigator.clipboard;

    target.__copyPath = "none";
    Object.defineProperty(navigator, "clipboard", {
      configurable: true,
      value: {
        writeText: async (text: string) => {
          target.__copyPath = "async";
          await native.writeText(text);
          target.__copiedReference = text;
        },
      },
    });
  });
  const copyButton = page.getByRole("button", { name: "Copier la référence" });
  await copyButton.focus();
  await expect(copyButton).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(page.getByTestId("copy-status")).toHaveText("Référence copiée.");
  await expect
    .poll(() =>
      page.evaluate(
        () => (window as unknown as { __copyPath?: string }).__copyPath,
      ),
    )
    .toBe("async");
  await expect
    .poll(() =>
      page.evaluate(
        () =>
          (window as unknown as { __copiedReference?: string })
            .__copiedReference,
      ),
    )
    .toBe(reference);
  await expect(copyButton).toBeFocused();

  // Repli si l'API asynchrone refuse : la zone texte et `execCommand`
  // prennent le relais, sans lecture du presse-papiers.
  await page.evaluate(() => {
    const target = window as unknown as { __copiedReference?: string };

    target.__copiedReference = undefined;

    Object.defineProperty(navigator, "clipboard", {
      configurable: true,
      value: {
        writeText: async () => {
          throw new Error("clipboard-write refused");
        },
      },
    });
    Object.defineProperty(document, "execCommand", {
      configurable: true,
      value: (command: string) => {
        target.__copiedReference =
          document.querySelector("textarea")?.value ?? "";
        return command === "copy";
      },
    });
  });
  await page.keyboard.press("Enter");
  await expect
    .poll(() =>
      page.evaluate(
        () =>
          (window as unknown as { __copiedReference?: string })
            .__copiedReference,
      ),
    )
    .toBe(reference);
  await expect(copyButton).toBeFocused();

  await page.getByRole("link", { name: "Suivre ma commande" }).click();
  await page.getByLabel("Téléphone").fill(CUSTOMER_PHONE);
  await page.getByRole("button", { name: "Suivre ma commande" }).click();

  await expect(page.getByTestId("order-reference")).toHaveText(reference);
  await expect(
    page.getByTestId("order-status-rail").locator('[data-step-state="current"]'),
  ).toContainText("En attente");
});

test("le suivi annonce et anime un changement de statut", async ({
  page,
  request,
}) => {
  const reference = await createOrder(request, {
    customer_name: "E2E Motion Cycle",
  });

  await trackInBrowser(page, reference);

  const current = () =>
    page
      .getByTestId("order-status-rail")
      .locator('[data-step-state="current"]');

  await expect(current()).toContainText("En attente");
  await expect(page.getByTestId("order-status")).toHaveText(
    "En attente du restaurant",
  );

  // Le restaurant accepte puis prépare : le suivi reçoit un statut différent.
  runApiTinker(
    `DB::table('orders')->where('reference', ${JSON.stringify(reference)})->update(['status' => 'preparing']);`,
  );

  const refresh = page.getByRole("button", { name: "Rafraîchir le statut" });
  const beforeRefresh = await page.evaluate(() => performance.now());
  await refresh.click();

  await expect(page.getByTestId("order-notice")).toHaveText(
    "Nouveau statut : En préparation.",
  );
  await expect(page.getByTestId("order-status")).toHaveText("En préparation");
  await expect(current()).toContainText("Prépa.");
  await expect(refresh).toBeFocused();

  const marker = current().locator(".motion-status-current");
  await expect(marker).toHaveCount(1);
  await expect(marker).toHaveAttribute("data-status", "preparing");
  const ring = marker.locator(".motion-status-ring");
  await expect(ring).toHaveCount(1);
  const ringStart = await ring.evaluate(
    (element) => element.getAnimations()[0]?.startTime ?? null,
  );
  expect(ringStart).not.toBeNull();
  expect(ringStart as number).toBeGreaterThanOrEqual(beforeRefresh);
});

test.describe("mouvement réduit", () => {
  test.use({ reducedMotion: "reduce" });

  test("le retour reste lisible et rien ne se déplace", async ({ page }) => {
    await page.goto(`/fr/restaurants/${BENIN}`);
    await page
      .getByRole("button", { name: `Ajouter ${BENIN_DISH} au panier` })
      .click();

    const feedback = page.getByTestId("cart-added-feedback");
    await expect(feedback).toBeVisible();
    expect(
      await feedback.evaluate(
        (element) => getComputedStyle(element).animationName,
      ),
    ).toBe("none");

    await page.getByRole("link", { name: "Panier, 1 article(s)" }).click();
    const cartContent = page.getByTestId("cart-content");
    await expect(cartContent).toBeVisible();
    expect(
      await cartContent.evaluate(
        (element) => getComputedStyle(element).animationName,
      ),
    ).toBe("none");

    await page.getByRole("link", { name: "Passer commande" }).click();
    await page.getByRole("radio", { name: /Livraison restaurant/ }).check();
    const addressStep = page.getByTestId("checkout-address-step");
    await expect(addressStep).toBeVisible();
    expect(
      await addressStep.evaluate(
        (element) => getComputedStyle(element).animationName,
      ),
    ).toBe("none");

    // Le parcours clavier reste intact : l'adresse est atteignable.
    await page.getByLabel("Adresse de livraison").focus();
    await expect(page.getByLabel("Adresse de livraison")).toBeFocused();
  });
});

test("contenus longs et HTML : texte lisible, aucun débordement ni exécution", async ({
  page,
  request,
}) => {
  const xssPayload = `<img src=x onerror="window.__xss=1">`;
  const longName = `E2E Motion ${xssPayload}${"A".repeat(73)}`;
  const longNote = `${xssPayload}${"B".repeat(450)}`;
  const longAddress = `12 rue ${xssPayload}${"C".repeat(212)}`;
  const cancelReason = `${xssPayload}${"D".repeat(100)}`;

  const reference = await createOrder(request, {
    customer_name: longName,
    fulfillment_type: "restaurant_delivery",
    delivery_address: longAddress,
    delivery_notes: longNote,
  });

  let dialogOpened = false;
  page.on("dialog", async (dialog) => {
    dialogOpened = true;
    await dialog.dismiss();
  });

  await page.setViewportSize({ width: 360, height: 800 });
  await trackInBrowser(page, reference);

  await expect(page.getByText(longName)).toBeVisible();
  await expect(page.getByText(longNote)).toBeVisible();
  await expect(page.getByText(longAddress)).toBeVisible();

  // Le motif d'annulation est aussi un champ utilisateur affiché : même
  // payload, même rendu texte, aucune exécution.
  const cancellation = await request.post(`${API_URL}/api/v1/orders/cancel`, {
    data: {
      reference,
      phone: CUSTOMER_PHONE,
      reason: cancelReason,
    },
    headers: { Accept: "application/json" },
  });

  expect(cancellation.status()).toBe(200);
  await page.getByRole("button", { name: "Rafraîchir le statut" }).click();
  await expect(page.getByTestId("order-cancellation-reason")).toContainText(
    cancelReason,
  );

  // Laisse le navigateur tenter les chargements d'images du payload avant de
  // conclure qu'aucun gestionnaire ne s'est exécuté.
  await page.waitForTimeout(100);

  const overflow = await page.evaluate(() => ({
    scroll: document.documentElement.scrollWidth,
    client: document.documentElement.clientWidth,
  }));

  expect(overflow.scroll).toBeLessThanOrEqual(overflow.client + 1);
  expect(
    await page.evaluate(
      () => (window as unknown as { __xss?: number }).__xss,
    ),
  ).toBeUndefined();
  expect(dialogOpened).toBe(false);
});
