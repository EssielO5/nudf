import { describe, expect, it } from "vitest";
import {
  CART_MAX_LINES,
  CART_MAX_QUANTITY,
  CART_STORAGE_KEY,
  addLine,
  itemCount,
  lineFor,
  parseCart,
  readCart,
  removeLine,
  replaceWith,
  setQuantity,
  subtotal,
  writeCart,
  type Cart,
  type CartDish,
  type CartRestaurant,
} from "@/lib/cart";

const restaurant: CartRestaurant = {
  id: 7,
  name: "Chez Awa",
  slug: "chez-awa",
  delivery_fee: 50000,
};

const otherRestaurant: CartRestaurant = {
  id: 8,
  name: "Chez Koffi",
  slug: "chez-koffi",
  delivery_fee: 75000,
};

const dish = (id: number, price = 250000): CartDish => ({
  id,
  name: `Plat ${id}`,
  price,
  image: null,
});

function memoryStorage(): Storage {
  const values = new Map<string, string>();

  return {
    get length() {
      return values.size;
    },
    clear: () => values.clear(),
    getItem: (key: string) => values.get(key) ?? null,
    key: (index: number) => [...values.keys()][index] ?? null,
    removeItem: (key: string) => {
      values.delete(key);
    },
    setItem: (key: string, value: string) => {
      values.set(key, value);
    },
  };
}

describe("panier local mono-restaurant (ticket #72)", () => {
  it("ajoute un plat, puis incrémente sa quantité sans doublon", () => {
    const first = addLine(null, restaurant, dish(1));

    expect(first.status).toBe("added");

    if (first.status !== "added") {
      return;
    }

    expect(first.cart.lines).toHaveLength(1);
    expect(first.cart.lines[0]?.quantity).toBe(1);

    const second = addLine(first.cart, restaurant, dish(1));

    if (second.status !== "added") {
      throw new Error("Ajout attendu.");
    }

    expect(second.cart.lines).toHaveLength(1);
    expect(second.cart.lines[0]?.quantity).toBe(2);
    expect(itemCount(second.cart)).toBe(2);
    expect(subtotal(second.cart)).toBe(500000);
  });

  it("borne la quantité à 20", () => {
    const result = addLine(null, restaurant, dish(1), CART_MAX_QUANTITY);

    if (result.status !== "added") {
      throw new Error("Ajout attendu.");
    }

    const updated = setQuantity(result.cart, 1, 40);

    expect(updated.lines[0]?.quantity).toBe(CART_MAX_QUANTITY);
  });

  it("refuse de mélanger deux restaurants et propose le remplacement", () => {
    const first = addLine(null, restaurant, dish(1));

    if (first.status !== "added") {
      throw new Error("Ajout attendu.");
    }

    const conflict = addLine(first.cart, otherRestaurant, dish(2));

    expect(conflict.status).toBe("switch_required");
    expect(first.cart.restaurant.id).toBe(restaurant.id);
    expect(first.cart.lines).toHaveLength(1);

    const replaced = replaceWith(otherRestaurant, dish(2));

    expect(replaced.restaurant.id).toBe(otherRestaurant.id);
    expect(replaced.lines).toHaveLength(1);
    expect(replaced.lines[0]?.dish_id).toBe(2);
  });

  it("modifie la quantité et retire une ligne", () => {
    const first = addLine(null, restaurant, dish(1));

    if (first.status !== "added") {
      throw new Error("Ajout attendu.");
    }

    const withTwo = setQuantity(first.cart, 1, 2);
    expect(lineFor(withTwo, 1)?.quantity).toBe(2);

    const without = removeLine(withTwo, 1);
    expect(without.lines).toEqual([]);
    expect(itemCount(without)).toBe(0);
    expect(subtotal(without)).toBe(0);
  });

  it("plafonne le nombre de lignes", () => {
    let cart: Cart | null = null;

    for (let index = 1; index <= CART_MAX_LINES; index += 1) {
      const result = addLine(cart, restaurant, dish(index));

      if (result.status !== "added") {
        throw new Error("Ajout attendu.");
      }

      cart = result.cart;
    }

    const overflow = addLine(cart, restaurant, dish(CART_MAX_LINES + 1));

    expect(overflow.status).toBe("line_limit");
  });

  it("persiste et relit un panier valide", () => {
    const storage = memoryStorage();
    const result = addLine(null, restaurant, dish(1));

    if (result.status !== "added") {
      throw new Error("Ajout attendu.");
    }

    writeCart(storage, result.cart);
    const reloaded = readCart(storage);

    expect(reloaded).not.toBeNull();
    expect(reloaded?.restaurant.id).toBe(restaurant.id);
    expect(reloaded?.lines[0]?.quantity).toBe(1);
  });

  it("rejette un stockage corrompu ou d'une autre version", () => {
    expect(parseCart("pas du json")).toBeNull();
    expect(parseCart(JSON.stringify({ version: 2 }))).toBeNull();
    expect(
      parseCart(
        JSON.stringify({
          version: 1,
          restaurant,
          lines: [{ dish_id: "1", name: "Plat", unit_price: 1, quantity: 1 }],
        }),
      ),
    ).toBeNull();

    const storage = memoryStorage();
    storage.setItem(CART_STORAGE_KEY, "{");

    expect(readCart(storage)).toBeNull();
  });

  it("ignore les lignes dupliquées et les quantités hors bornes à la relecture", () => {
    const cart = parseCart(
      JSON.stringify({
        version: 1,
        restaurant,
        lines: [
          {
            dish_id: 1,
            name: "Plat",
            unit_price: 100,
            image: null,
            quantity: 99,
          },
          {
            dish_id: 1,
            name: "Plat bis",
            unit_price: 100,
            image: null,
            quantity: 1,
          },
        ],
        updated_at: "2026-11-27T10:00:00.000Z",
      }),
    );

    expect(cart?.lines).toHaveLength(1);
    expect(cart?.lines[0]?.quantity).toBe(CART_MAX_QUANTITY);
  });

  it("supprime la clé de stockage quand le panier est vidé", () => {
    const storage = memoryStorage();
    storage.setItem(CART_STORAGE_KEY, "{}");

    writeCart(storage, null);

    expect(storage.getItem(CART_STORAGE_KEY)).toBeNull();
  });
});
