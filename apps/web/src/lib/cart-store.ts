"use client";

import { useSyncExternalStore } from "react";
import {
  addLine,
  itemCount,
  readCart,
  removeLine,
  replaceWith,
  setQuantity,
  subtotal,
  writeCart,
  type AddResult,
  type Cart,
  type CartDish,
  type CartRestaurant,
} from "@/lib/cart";

/**
 * Magasin du panier local (ticket #72, ADR-028).
 *
 * Aucun provider ne doit envelopper le rendu serveur : un état client qui
 * re-rend l'arbre complet pendant l'hydratation peut dupliquer la page dans le
 * DOM. Ce store externe ne réveille que les composants abonnés (en-tête,
 * boutons de plat, panier et checkout).
 */

interface CartState {
  cart: Cart | null;
  hydrated: boolean;
}

const SERVER_STATE: CartState = Object.freeze({
  cart: null,
  hydrated: false,
});

let state: CartState = SERVER_STATE;
let initialized = false;
const listeners = new Set<() => void>();

function storage(): Storage | null {
  if (typeof window === "undefined") {
    return null;
  }

  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

function emit(): void {
  for (const listener of listeners) {
    listener();
  }
}

function initialize(): void {
  if (initialized || typeof window === "undefined") {
    return;
  }

  initialized = true;
  state = {
    cart: readCart(storage()),
    hydrated: true,
  };
  emit();
}

function subscribe(listener: () => void): () => void {
  initialize();
  listeners.add(listener);

  return () => {
    listeners.delete(listener);
  };
}

function snapshot(): CartState {
  return state;
}

function serverSnapshot(): CartState {
  return SERVER_STATE;
}

function commit(next: Cart | null): void {
  state = { cart: next, hydrated: true };
  writeCart(storage(), next);
  emit();
}

export function addToCart(
  restaurant: CartRestaurant,
  dish: CartDish,
  quantity = 1,
): AddResult {
  initialize();

  const result = addLine(state.cart, restaurant, dish, quantity);

  if (result.status === "added") {
    commit(result.cart);
  }

  return result;
}

export function replaceCartWith(
  restaurant: CartRestaurant,
  dish: CartDish,
  quantity = 1,
): void {
  initialize();
  commit(replaceWith(restaurant, dish, quantity));
}

export function setCartQuantity(dishId: number, quantity: number): void {
  initialize();

  if (state.cart === null) {
    return;
  }

  commit(setQuantity(state.cart, dishId, quantity));
}

export function removeFromCart(dishId: number): void {
  initialize();

  if (state.cart === null) {
    return;
  }

  commit(removeLine(state.cart, dishId));
}

export function clearCart(): void {
  initialize();
  commit(null);
}

export interface CartStore extends CartState {
  count: number;
  subtotal: number;
  add: typeof addToCart;
  replaceWith: typeof replaceCartWith;
  setQuantity: typeof setCartQuantity;
  remove: typeof removeFromCart;
  clear: typeof clearCart;
}

/**
 * Hook du panier : une seule souscription par composant, aucun provider.
 * Le serveur rend toujours l'état vide ; le navigateur hydrate depuis
 * `localStorage`.
 */
export function useCartStore(): CartStore {
  const current = useSyncExternalStore(subscribe, snapshot, serverSnapshot);

  return {
    cart: current.cart,
    hydrated: current.hydrated,
    count: itemCount(current.cart),
    subtotal: subtotal(current.cart),
    add: addToCart,
    replaceWith: replaceCartWith,
    setQuantity: setCartQuantity,
    remove: removeFromCart,
    clear: clearCart,
  };
}
