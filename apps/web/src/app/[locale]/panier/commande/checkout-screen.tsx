"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useTranslations } from "next-intl";
import { useRef, useState } from "react";
import {
  PlaceOrderPayloadSchema,
  type AuthUser,
  type OrderFulfillmentType,
  type PlaceOrderPayload,
} from "@nudf/shared-types";
import { AuthField } from "@/components/auth/auth-field";
import { useCartStore } from "@/lib/cart-store";
import { ApiClientError } from "@/lib/api-error";
import { fieldErrors } from "@/lib/auth-client";
import {
  checkoutAttemptKey,
  checkoutFingerprint,
  clearCheckoutAttempt,
} from "@/lib/checkout-attempt";
import { formatPriceFcfa } from "@/lib/format";
import {
  newIdempotencyKey,
  normalizePhoneInput,
  orderErrorMessage,
  placeClientOrder,
  placeOrder,
  rememberOrder,
} from "@/lib/order-client";

interface CheckoutFields {
  name: string;
  phone: string;
  fulfillment: OrderFulfillmentType;
  address: string;
  notes: string;
}

/**
 * Checkout invité (ticket #72, ADR-028).
 *
 * Le client saisit son nom, son téléphone, le retrait ou la livraison, une
 * adresse si nécessaire et une note. Le paiement se fait en espèces à la
 * remise ou à la livraison : le paiement en ligne est annoncé indisponible.
 * Une clé d'idempotence conserve une nouvelle tentative après une panne
 * réseau, et ne change qu'après une modification du formulaire.
 */
export function CheckoutScreen({
  locale,
  client,
}: {
  locale: string;
  client: Pick<AuthUser, "name" | "phone"> | null;
}): React.JSX.Element {
  const t = useTranslations("Checkout");
  const cartT = useTranslations("Cart");
  const router = useRouter();
  const { cart, hydrated, subtotal, clear } = useCartStore();
  const [fields, setFields] = useState<CheckoutFields>({
    name: client?.name ?? "",
    phone: client?.phone ?? "",
    fulfillment: "pickup",
    address: "",
    notes: "",
  });
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [validation, setValidation] = useState<Record<string, string[]>>({});
  const idempotencyKey = useRef<string | null>(null);

  if (!hydrated) {
    return (
      <main className="container py-10">
        <p className="text-sm text-muted-foreground">{cartT("loading")}</p>
      </main>
    );
  }

  if (cart === null || cart.lines.length === 0) {
    return (
      <main className="container flex flex-col items-start py-10">
        <h1 className="font-display text-4xl font-extrabold">{t("title")}</h1>
        <p className="mt-4 max-w-prose text-sm text-muted-foreground">
          {t("empty")}
        </p>
        <Link
          href={`/${locale}/panier`}
          className="mt-4 inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("back_to_cart")}
        </Link>
      </main>
    );
  }

  const deliveryFee =
    fields.fulfillment === "restaurant_delivery"
      ? cart.restaurant.delivery_fee
      : 0;
  const total = subtotal + deliveryFee;

  function change<K extends keyof CheckoutFields>(
    key: K,
    value: CheckoutFields[K],
  ): void {
    setFields((current) => ({ ...current, [key]: value }));
    idempotencyKey.current = null;
    setError(null);
  }

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending || cart === null) {
      return;
    }

    const address = fields.address.trim();
    const notes = fields.notes.trim();

    const candidate: Omit<PlaceOrderPayload, "idempotency_key"> = {
      restaurant_id: cart.restaurant.id,
      fulfillment_type: fields.fulfillment,
      customer_name: fields.name.trim(),
      customer_phone: normalizePhoneInput(fields.phone),
      delivery_address:
        fields.fulfillment === "restaurant_delivery"
          ? address === ""
            ? null
            : address
          : null,
      delivery_notes: notes === "" ? null : notes,
      payment_method: "cash",
      items: cart.lines.map((line) => ({
        dish_id: line.dish_id,
        quantity: line.quantity,
        unit_price: line.unit_price,
      })),
    };

    // La clé est mémorisée avec l'empreinte du payload : un rechargement
    // après une réponse perdue rejoue la même commande au lieu d'en créer une
    // seconde. Un champ modifié change l'empreinte et donc la clé.
    let key = idempotencyKey.current;

    if (key === null) {
      key = checkoutAttemptKey(
        await checkoutFingerprint(candidate),
        newIdempotencyKey,
      );
    }

    idempotencyKey.current = key;

    const parsed = PlaceOrderPayloadSchema.safeParse({
      ...candidate,
      idempotency_key: key,
    });

    if (!parsed.success) {
      const issues: Record<string, string[]> = {};

      for (const issue of parsed.error.issues) {
        const path = issue.path.join(".") || "form";
        issues[path] = [...(issues[path] ?? []), issue.message];
      }

      setValidation(issues);
      setError(t("validation_error"));
      return;
    }

    setValidation({});
    setError(null);
    setPending(true);

    try {
      const order =
        client === null
          ? await placeOrder(parsed.data)
          : await placeClientOrder(parsed.data);
      clearCheckoutAttempt();
      rememberOrder(order);
      clear();
      router.push(`/${locale}/commandes/${order.reference}`);
    } catch (exception: unknown) {
      if (exception instanceof ApiClientError) {
        setValidation(fieldErrors(exception));
      }

      setError(orderErrorMessage(exception, t("error")));
      setPending(false);
    }
  }

  return (
    <main className="container py-10">
      <h1 className="font-display text-4xl font-extrabold">{t("title")}</h1>
      <p className="mt-2 max-w-prose text-sm leading-relaxed text-muted-foreground">
        {t("intro", { restaurant: cart.restaurant.name })}
      </p>

      <div className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_320px]">
        <form onSubmit={handleSubmit} noValidate className="min-w-0">
          <section aria-labelledby="checkout-contact" className="border border-border bg-card p-5">
            <h2 id="checkout-contact" className="font-display text-xl font-bold">
              {t("contact_title")}
            </h2>
            {client === null ? null : (
              <p className="mt-2 border border-primary/40 bg-primary/5 p-3 text-sm">
                {t("account_note", { name: client.name })}
              </p>
            )}
            <div className="mt-4 grid gap-4 sm:grid-cols-2">
              <AuthField
                id="checkout-name"
                name="name"
                label={t("name_label")}
                placeholder={t("name_placeholder")}
                autoComplete="name"
                value={fields.name}
                onChange={(event) => change("name", event.target.value)}
                errors={validation.customer_name}
                required
              />
              <AuthField
                id="checkout-phone"
                name="phone"
                type="tel"
                inputMode="tel"
                label={t("phone_label")}
                hint={t("phone_hint")}
                placeholder={t("phone_placeholder")}
                autoComplete="tel"
                value={fields.phone}
                onChange={(event) => change("phone", event.target.value)}
                errors={validation.customer_phone}
                required
              />
            </div>
          </section>

          <fieldset className="mt-6 border border-border bg-card p-5">
            <legend className="px-1 font-display text-xl font-bold">
              {t("fulfillment_title")}
            </legend>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
              <label
                className={`flex min-h-14 cursor-pointer items-start gap-3 border p-3 ${
                  fields.fulfillment === "pickup"
                    ? "border-primary bg-primary/5"
                    : "border-border"
                }`}
              >
                <input
                  type="radio"
                  name="fulfillment"
                  value="pickup"
                  checked={fields.fulfillment === "pickup"}
                  onChange={() => change("fulfillment", "pickup")}
                  className="mt-1 h-4 w-4 accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
                <span>
                  <span className="block text-sm font-bold">
                    {t("pickup")}
                  </span>
                  <span className="mt-0.5 block text-xs text-muted-foreground">
                    {t("pickup_hint")}
                  </span>
                </span>
              </label>
              <label
                className={`flex min-h-14 cursor-pointer items-start gap-3 border p-3 ${
                  fields.fulfillment === "restaurant_delivery"
                    ? "border-primary bg-primary/5"
                    : "border-border"
                }`}
              >
                <input
                  type="radio"
                  name="fulfillment"
                  value="restaurant_delivery"
                  checked={fields.fulfillment === "restaurant_delivery"}
                  onChange={() =>
                    change("fulfillment", "restaurant_delivery")
                  }
                  className="mt-1 h-4 w-4 accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
                <span>
                  <span className="block text-sm font-bold">
                    {t("delivery")}
                  </span>
                  <span className="mt-0.5 block text-xs text-muted-foreground">
                    {cart.restaurant.delivery_fee === 0
                      ? t("delivery_free")
                      : t("delivery_fee", {
                          price: formatPriceFcfa(
                            cart.restaurant.delivery_fee,
                          ),
                        })}
                  </span>
                </span>
              </label>
            </div>

            {fields.fulfillment === "restaurant_delivery" ? (
              <div className="mt-4">
                <AuthField
                  id="checkout-address"
                  name="address"
                  label={t("address_label")}
                  placeholder={t("address_placeholder")}
                  autoComplete="street-address"
                  value={fields.address}
                  onChange={(event) => change("address", event.target.value)}
                  errors={validation.delivery_address}
                  required
                />
              </div>
            ) : null}
          </fieldset>

          <section aria-labelledby="checkout-note" className="mt-6 border border-border bg-card p-5">
            <h2 id="checkout-note" className="font-display text-xl font-bold">
              {t("notes_title")}
            </h2>
            <label
              htmlFor="checkout-notes"
              className="mt-3 block text-sm font-semibold"
            >
              {t("notes_label")}
            </label>
            <p id="checkout-notes-hint" className="mt-1 text-xs text-muted-foreground">
              {t("notes_hint")}
            </p>
            <textarea
              id="checkout-notes"
              name="notes"
              rows={3}
              maxLength={500}
              value={fields.notes}
              onChange={(event) => change("notes", event.target.value)}
              aria-describedby="checkout-notes-hint"
              aria-invalid={validation.delivery_notes === undefined ? undefined : true}
              className="mt-2 min-h-24 w-full border border-input bg-background px-3 py-2 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
            {validation.delivery_notes === undefined ? null : (
              <p role="alert" className="mt-1 text-sm text-destructive">
                {validation.delivery_notes.join(" ")}
              </p>
            )}
          </section>

          <section
            aria-labelledby="checkout-payment"
            className="mt-6 border border-primary/40 bg-primary/5 p-5"
          >
            <h2 id="checkout-payment" className="font-display text-xl font-bold">
              {t("payment_title")}
            </h2>
            <p className="mt-2 text-sm leading-relaxed">{t("cash_notice")}</p>
            <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
              {t("online_disabled")}
            </p>
          </section>

          {error === null ? null : (
            <p
              role="alert"
              className="mt-4 border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
            >
              {error}
            </p>
          )}

          <div className="mt-6 flex flex-wrap items-center gap-4">
            <button
              type="submit"
              disabled={pending}
              className="inline-flex min-h-11 items-center justify-center bg-primary px-5 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70"
            >
              {pending ? t("submitting") : t("submit")}
            </button>
            <Link
              href={`/${locale}/panier`}
              className="text-sm font-semibold underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("back_to_cart")}
            </Link>
          </div>
        </form>

        <aside className="h-fit border border-border bg-card p-5">
          <h2 className="font-display text-xl font-bold">
            {t("summary_title")}
          </h2>
          <ul className="mt-3 flex flex-col border-t border-border text-sm">
            {cart.lines.map((line) => (
              <li
                key={line.dish_id}
                className="flex justify-between gap-3 border-b border-border py-2"
              >
                <span className="min-w-0 break-words">
                  {line.quantity} x {line.name}
                </span>
                <span className="shrink-0 font-medium">
                  {formatPriceFcfa(line.unit_price * line.quantity)}
                </span>
              </li>
            ))}
          </ul>
          <dl className="mt-3 flex flex-col gap-1.5 text-sm">
            <div className="flex justify-between gap-3">
              <dt className="text-muted-foreground">{cartT("subtotal")}</dt>
              <dd className="font-medium">{formatPriceFcfa(subtotal)}</dd>
            </div>
            <div className="flex justify-between gap-3">
              <dt className="text-muted-foreground">{cartT("delivery_fee")}</dt>
              <dd className="font-medium">
                {deliveryFee === 0
                  ? cartT("delivery_free")
                  : formatPriceFcfa(deliveryFee)}
              </dd>
            </div>
            <div className="mt-2 flex justify-between gap-3 border-t border-border pt-2 text-base font-bold">
              <dt>{t("total")}</dt>
              <dd data-testid="checkout-total">{formatPriceFcfa(total)}</dd>
            </div>
          </dl>
          <p className="mt-3 text-xs leading-relaxed text-muted-foreground">
            {t("summary_hint")}
          </p>
        </aside>
      </div>
    </main>
  );
}
