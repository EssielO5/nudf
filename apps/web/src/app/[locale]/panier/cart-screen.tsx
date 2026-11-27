"use client";

import Image from "next/image";
import Link from "next/link";
import { Minus, Plus, ShoppingBag, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import { useCartStore } from "@/lib/cart-store";
import { CART_MAX_QUANTITY } from "@/lib/cart";
import { formatPriceFcfa } from "@/lib/format";

/**
 * Panier local du visiteur (ticket #72, ADR-028).
 *
 * Le panier reste mono-restaurant et survit au rechargement. Les montants
 * affichés sont des repères : le serveur les recalcule au checkout.
 */
export function CartScreen({ locale }: { locale: string }): React.JSX.Element {
  const t = useTranslations("Cart");
  const { cart, hydrated, subtotal, setQuantity, remove, clear } =
    useCartStore();
  const [confirmClear, setConfirmClear] = useState(false);

  if (!hydrated) {
    return (
      <main className="container py-10">
        <p className="text-sm text-muted-foreground">{t("loading")}</p>
      </main>
    );
  }

  if (cart === null || cart.lines.length === 0) {
    return (
      <main className="container flex flex-col items-start py-10">
        <h1 className="font-display text-4xl font-extrabold">{t("title")}</h1>
        <div className="mt-8 flex w-full flex-col items-start gap-4 border border-dashed border-border p-8">
          <ShoppingBag size={40} aria-hidden="true" className="text-muted-foreground" />
          <h2 className="font-display text-2xl font-bold">{t("empty_title")}</h2>
          <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
            {t("empty_body")}
          </p>
          <Link
            href={`/${locale}/restaurants`}
            className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("empty_cta")}
          </Link>
        </div>
      </main>
    );
  }

  const deliveryFee = cart.restaurant.delivery_fee;

  return (
    <main className="container py-10">
      <h1 className="font-display text-4xl font-extrabold">{t("title")}</h1>
      <p className="mt-2 text-sm text-muted-foreground">
        {t("restaurant_hint", {
          name: cart.restaurant.name,
        })}
      </p>

      <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_320px]">
        <section aria-labelledby="cart-lines-title" className="min-w-0">
          <h2 id="cart-lines-title" className="sr-only">
            {t("lines_title")}
          </h2>
          <ul className="flex flex-col border-t border-border">
            {cart.lines.map((line) => (
              <li
                key={line.dish_id}
                className="flex flex-col gap-4 border-b border-border py-4 sm:flex-row sm:items-start"
              >
                {line.image === null ? (
                  <div
                    aria-hidden="true"
                    className="grid h-20 w-20 shrink-0 place-items-center border border-border bg-secondary text-muted-foreground"
                  >
                    <ShoppingBag size={24} />
                  </div>
                ) : (
                  <Image
                    src={line.image}
                    alt=""
                    width={80}
                    height={80}
                    sizes="80px"
                    loading="lazy"
                    className="h-20 w-20 shrink-0 border border-border object-cover"
                  />
                )}
                <div className="min-w-0 flex-1">
                  <div className="flex items-baseline justify-between gap-3">
                    <p className="break-words font-display text-lg font-bold">
                      {line.name}
                    </p>
                    <p className="shrink-0 text-sm font-bold">
                      {formatPriceFcfa(line.unit_price * line.quantity)}
                    </p>
                  </div>
                  <p className="mt-1 text-xs text-muted-foreground">
                    {t("unit_price", { price: formatPriceFcfa(line.unit_price) })}
                  </p>
                  <div className="mt-3 flex flex-wrap items-center gap-3">
                    <div
                      className="inline-flex min-h-11 items-center border border-border"
                      role="group"
                      aria-label={t("quantity_group", { name: line.name })}
                    >
                      <button
                        type="button"
                        onClick={() =>
                          setQuantity(line.dish_id, line.quantity - 1)
                        }
                        disabled={line.quantity <= 1}
                        aria-label={t("decrease", { name: line.name })}
                        className="grid h-11 w-11 place-items-center text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40"
                      >
                        <Minus size={14} aria-hidden="true" />
                      </button>
                      <span className="min-w-8 text-center text-sm font-bold">
                        {line.quantity}
                      </span>
                      <button
                        type="button"
                        onClick={() =>
                          setQuantity(
                            line.dish_id,
                            Math.min(CART_MAX_QUANTITY, line.quantity + 1),
                          )
                        }
                        disabled={line.quantity >= CART_MAX_QUANTITY}
                        aria-label={t("increase", { name: line.name })}
                        className="grid h-11 w-11 place-items-center text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-40"
                      >
                        <Plus size={14} aria-hidden="true" />
                      </button>
                    </div>
                    <button
                      type="button"
                      onClick={() => remove(line.dish_id)}
                      className="inline-flex min-h-11 items-center gap-1.5 text-xs font-semibold text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                      <Trash2 size={14} aria-hidden="true" />
                      {t("remove")}
                    </button>
                  </div>
                </div>
              </li>
            ))}
          </ul>

          <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
            <Link
              href={`/${locale}/restaurants/${cart.restaurant.slug}`}
              className="text-sm font-semibold underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("add_more")}
            </Link>
            {confirmClear ? (
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => {
                    clear();
                    setConfirmClear(false);
                  }}
                  className="inline-flex min-h-11 items-center border border-destructive px-3 text-xs font-bold text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                >
                  {t("clear_confirm")}
                </button>
                <button
                  type="button"
                  onClick={() => setConfirmClear(false)}
                  className="inline-flex min-h-11 items-center border border-border px-3 text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                >
                  {t("clear_cancel")}
                </button>
              </div>
            ) : (
              <button
                type="button"
                onClick={() => setConfirmClear(true)}
                className="text-xs font-semibold text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
              >
                {t("clear")}
              </button>
            )}
          </div>
        </section>

        <aside className="h-fit border border-border bg-card p-5">
          <h2 className="font-display text-xl font-bold">{t("summary_title")}</h2>
          <dl className="mt-4 flex flex-col gap-2 text-sm">
            <div className="flex justify-between gap-3">
              <dt className="text-muted-foreground">{t("subtotal")}</dt>
              <dd className="font-medium">{formatPriceFcfa(subtotal)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted-foreground">{t("delivery_fee")}</dt>
              <dd className="font-medium">
                {deliveryFee === 0
                  ? t("delivery_free")
                  : t("delivery_estimate", {
                      price: formatPriceFcfa(deliveryFee),
                    })}
              </dd>
            </div>
            <div className="mt-2 flex justify-between gap-3 border-t border-border pt-2 text-base font-bold">
              <dt>{t("total_estimate")}</dt>
              <dd>{formatPriceFcfa(subtotal + deliveryFee)}</dd>
            </div>
          </dl>
          <p className="mt-3 text-xs leading-relaxed text-muted-foreground">
            {t("total_hint")}
          </p>
          <Link
            href={`/${locale}/panier/commande`}
            className="mt-5 inline-flex min-h-11 w-full items-center justify-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("checkout")}
          </Link>
        </aside>
      </div>
    </main>
  );
}
