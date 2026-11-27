"use client";

import Link from "next/link";
import { ShoppingBag } from "lucide-react";
import { useTranslations } from "next-intl";
import { useCartStore } from "@/lib/cart-store";

/**
 * Lien panier de l'en-tête (ticket #72).
 *
 * Le compteur reste vide avant l'hydratation : le serveur ne connaît pas le
 * panier local et ne doit pas rendre un nombre différent du navigateur.
 */
export function CartLink({ locale }: { locale: string }): React.JSX.Element {
  const t = useTranslations("Cart");
  const { count, hydrated } = useCartStore();

  return (
    <Link
      href={`/${locale}/panier`}
      className="relative inline-flex min-h-11 min-w-11 items-center justify-center gap-1.5 text-sm font-semibold text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
      aria-label={
        hydrated && count > 0
          ? t("nav_with_count", { count })
          : t("nav")
      }
    >
      <ShoppingBag size={18} aria-hidden="true" />
      <span className="hidden sm:inline">{t("nav")}</span>
      <span
        aria-hidden="true"
        className="grid h-5 min-w-5 place-items-center"
      >
        {hydrated && count > 0 ? (
          <span
            key={count}
            data-testid="cart-count"
            className="motion-cart-pop grid h-5 min-w-5 place-items-center bg-accent px-1 text-[0.6875rem] font-bold tabular-nums text-accent-foreground"
          >
            {count}
          </span>
        ) : null}
      </span>
    </Link>
  );
}
