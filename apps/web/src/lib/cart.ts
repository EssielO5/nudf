/**
 * Panier local mono-restaurant (ticket #72, ADR-028).
 *
 * Le panier vit dans `localStorage` et ne contient que des plats d'un seul
 * restaurant. Toutes les opérations sont pures : le fournisseur React ne fait
 * que conserver l'état et le persister. Le serveur reste l'autorité sur les
 * prix et la disponibilité.
 */

export const CART_STORAGE_KEY = "nudf.cart.v1";
export const CART_VERSION = 1;
export const CART_MAX_QUANTITY = 20;
export const CART_MAX_LINES = 50;

export interface CartRestaurant {
  id: number;
  name: string;
  slug: string;
  delivery_fee: number;
}

export interface CartLine {
  dish_id: number;
  name: string;
  unit_price: number;
  image: string | null;
  quantity: number;
}

export interface Cart {
  version: typeof CART_VERSION;
  restaurant: CartRestaurant;
  lines: CartLine[];
  updated_at: string;
}

export interface CartDish {
  id: number;
  name: string;
  price: number;
  image: string | null;
}

export type AddResult =
  | { status: "added"; cart: Cart }
  | { status: "switch_required" }
  | { status: "line_limit" };

function clampQuantity(quantity: number): number {
  if (!Number.isFinite(quantity)) {
    return 1;
  }

  return Math.min(
    CART_MAX_QUANTITY,
    Math.max(1, Math.trunc(quantity)),
  );
}

function sanitizeRestaurant(value: unknown): CartRestaurant | null {
  if (typeof value !== "object" || value === null) {
    return null;
  }

  const candidate = value as Record<string, unknown>;

  if (
    typeof candidate.id !== "number" ||
    !Number.isInteger(candidate.id) ||
    candidate.id <= 0 ||
    typeof candidate.name !== "string" ||
    candidate.name.trim() === "" ||
    typeof candidate.slug !== "string" ||
    candidate.slug.trim() === "" ||
    typeof candidate.delivery_fee !== "number" ||
    !Number.isInteger(candidate.delivery_fee) ||
    candidate.delivery_fee < 0
  ) {
    return null;
  }

  return {
    id: candidate.id,
    name: candidate.name.slice(0, 180),
    slug: candidate.slug.slice(0, 180),
    delivery_fee: candidate.delivery_fee,
  };
}

function sanitizeLine(value: unknown): CartLine | null {
  if (typeof value !== "object" || value === null) {
    return null;
  }

  const candidate = value as Record<string, unknown>;

  if (
    typeof candidate.dish_id !== "number" ||
    !Number.isInteger(candidate.dish_id) ||
    candidate.dish_id <= 0 ||
    typeof candidate.name !== "string" ||
    candidate.name.trim() === "" ||
    typeof candidate.unit_price !== "number" ||
    !Number.isInteger(candidate.unit_price) ||
    candidate.unit_price < 0 ||
    typeof candidate.quantity !== "number" ||
    !Number.isInteger(candidate.quantity) ||
    candidate.quantity < 1 ||
    (candidate.image !== null && typeof candidate.image !== "string")
  ) {
    return null;
  }

  return {
    dish_id: candidate.dish_id,
    name: candidate.name.slice(0, 180),
    unit_price: candidate.unit_price,
    image: candidate.image,
    quantity: clampQuantity(candidate.quantity),
  };
}

/** Relit un panier sérialisé en rejetant toute forme inattendue. */
export function parseCart(raw: string | null): Cart | null {
  if (raw === null || raw.trim() === "") {
    return null;
  }

  let parsed: unknown;

  try {
    parsed = JSON.parse(raw);
  } catch {
    return null;
  }

  if (typeof parsed !== "object" || parsed === null) {
    return null;
  }

  const candidate = parsed as Record<string, unknown>;

  if (candidate.version !== CART_VERSION) {
    return null;
  }

  const restaurant = sanitizeRestaurant(candidate.restaurant);

  if (restaurant === null || !Array.isArray(candidate.lines)) {
    return null;
  }

  const lines: CartLine[] = [];
  const seen = new Set<number>();

  for (const value of candidate.lines.slice(0, CART_MAX_LINES)) {
    const line = sanitizeLine(value);

    if (line === null || seen.has(line.dish_id)) {
      continue;
    }

    seen.add(line.dish_id);
    lines.push(line);
  }

  if (lines.length === 0) {
    return null;
  }

  return {
    version: CART_VERSION,
    restaurant,
    lines,
    updated_at:
      typeof candidate.updated_at === "string"
        ? candidate.updated_at
        : new Date().toISOString(),
  };
}

/** Charge le panier depuis un stockage navigateur, sans jamais lever. */
export function readCart(storage: Storage | null): Cart | null {
  if (storage === null) {
    return null;
  }

  try {
    return parseCart(storage.getItem(CART_STORAGE_KEY));
  } catch {
    return null;
  }
}

/** Écrit le panier ; une suppression explicite utilise `clearCart`. */
export function writeCart(storage: Storage | null, cart: Cart | null): void {
  if (storage === null) {
    return;
  }

  try {
    if (cart === null) {
      storage.removeItem(CART_STORAGE_KEY);
      return;
    }

    storage.setItem(CART_STORAGE_KEY, JSON.stringify(cart));
  } catch {
    // Quota ou mode privé : le panier reste utilisable en mémoire.
  }
}

export function itemCount(cart: Cart | null): number {
  if (cart === null) {
    return 0;
  }

  return cart.lines.reduce((total, line) => total + line.quantity, 0);
}

export function subtotal(cart: Cart | null): number {
  if (cart === null) {
    return 0;
  }

  return cart.lines.reduce(
    (total, line) => total + line.unit_price * line.quantity,
    0,
  );
}

function stamp(cart: Omit<Cart, "updated_at">): Cart {
  return { ...cart, updated_at: new Date().toISOString() };
}

/**
 * Ajoute un plat. Un panier d'un autre restaurant n'est jamais modifié :
 * l'appelant doit demander une confirmation puis appeler `replaceWith`.
 */
export function addLine(
  cart: Cart | null,
  restaurant: CartRestaurant,
  dish: CartDish,
  quantity = 1,
): AddResult {
  if (cart !== null && cart.restaurant.id !== restaurant.id) {
    return { status: "switch_required" };
  }

  const safeQuantity = clampQuantity(quantity);

  if (cart === null) {
    return {
      status: "added",
      cart: stamp({
        version: CART_VERSION,
        restaurant,
        lines: [
          {
            dish_id: dish.id,
            name: dish.name,
            unit_price: dish.price,
            image: dish.image,
            quantity: safeQuantity,
          },
        ],
      }),
    };
  }

  const existing = cart.lines.find((line) => line.dish_id === dish.id);

  if (existing !== undefined) {
    return {
      status: "added",
      cart: stamp({
        ...cart,
        lines: cart.lines.map((line) =>
          line.dish_id === dish.id
            ? { ...line, quantity: clampQuantity(line.quantity + safeQuantity) }
            : line,
        ),
      }),
    };
  }

  if (cart.lines.length >= CART_MAX_LINES) {
    return { status: "line_limit" };
  }

  return {
    status: "added",
    cart: stamp({
      ...cart,
      lines: [
        ...cart.lines,
        {
          dish_id: dish.id,
          name: dish.name,
          unit_price: dish.price,
          image: dish.image,
          quantity: safeQuantity,
        },
      ],
    }),
  };
}

/** Vide le panier existant et ajoute le premier plat du nouveau restaurant. */
export function replaceWith(
  restaurant: CartRestaurant,
  dish: CartDish,
  quantity = 1,
): Cart {
  return stamp({
    version: CART_VERSION,
    restaurant,
    lines: [
      {
        dish_id: dish.id,
        name: dish.name,
        unit_price: dish.price,
        image: dish.image,
        quantity: clampQuantity(quantity),
      },
    ],
  });
}

export function setQuantity(
  cart: Cart,
  dishId: number,
  quantity: number,
): Cart {
  return stamp({
    ...cart,
    lines: cart.lines.map((line) =>
      line.dish_id === dishId
        ? { ...line, quantity: clampQuantity(quantity) }
        : line,
    ),
  });
}

export function removeLine(cart: Cart, dishId: number): Cart {
  return stamp({
    ...cart,
    lines: cart.lines.filter((line) => line.dish_id !== dishId),
  });
}

export function lineFor(cart: Cart | null, dishId: number): CartLine | null {
  return cart?.lines.find((line) => line.dish_id === dishId) ?? null;
}
