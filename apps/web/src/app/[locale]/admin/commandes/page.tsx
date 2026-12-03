import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import type { OrderStatus } from "@nudf/shared-types";
import { Pagination } from "@/components/pagination";
import { ApiClientError } from "@/lib/api-client";
import { ADMIN_ORDER_STATUS_CLASS } from "@/lib/admin-order-status";
import {
  RESTAURANT_OPTIONS_LIMIT,
  RESTAURANT_SEARCH_MAX_LENGTH,
  parseRestaurantSearch,
} from "@/lib/admin-orders-filters";
import {
  getAdminOrders,
  getAdminRestaurantOptions,
} from "@/lib/admin-orders-server";
import { getSessionUser } from "@/lib/auth-server";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";

interface AdminOrdersPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}

const ORDER_STATUSES = new Set<OrderStatus>([
  "pending",
  "confirmed",
  "preparing",
  "ready",
  "delivered",
  "cancelled",
]);

function single(
  value: string | string[] | undefined,
): string | undefined {
  return typeof value === "string" ? value : undefined;
}

function selectedStatus(value: string | undefined): OrderStatus | undefined {
  return value !== undefined && ORDER_STATUSES.has(value as OrderStatus)
    ? (value as OrderStatus)
    : undefined;
}

function dateParam(value: string | undefined): string | undefined {
  if (value === undefined || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return undefined;
  }

  const date = new Date(`${value}T00:00:00Z`);

  // Refuse une date de calendrier impossible (2026-99-99) : le filtre est
  // ignoré plutôt que de renvoyer l'admin vers la page d'erreur.
  return Number.isNaN(date.getTime()) ||
    date.toISOString().slice(0, 10) !== value
    ? undefined
    : value;
}

function positiveInt(
  value: string | undefined,
  max: number,
): number | undefined {
  if (value === undefined) {
    return undefined;
  }

  const parsed = Number(value);

  return Number.isInteger(parsed) && parsed >= 1 && parsed <= max
    ? parsed
    : undefined;
}

export async function generateMetadata({
  params,
}: AdminOrdersPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "AdminOrders" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Liste admin des commandes, en lecture seule (ticket #75).
 *
 * Les filtres sont des paramètres d'URL relus côté serveur : la page reste
 * partageable et la pagination ne dépend d'aucun état client. L'API applique
 * le rôle admin, la Policy et les quotas ; cette page ne fait que présenter.
 */
export default async function AdminOrdersPage({
  params,
  searchParams,
}: AdminOrdersPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const query = await searchParams;
  const status = selectedStatus(single(query.status));
  const restaurantId = positiveInt(single(query.restaurant_id), 2_147_483_647);
  const restaurantSearch = parseRestaurantSearch(single(query.restaurant_q));
  const from = dateParam(single(query.from));
  const to = dateParam(single(query.to));
  const page = positiveInt(single(query.page), 10_000);

  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "admin") {
    notFound();
  }

  const t = await getTranslations({ locale, namespace: "AdminOrders" });
  const orderT = await getTranslations({ locale, namespace: "Order" });

  // Les options du filtre viennent d'une route bornée : `id` et `name`
  // seulement, fiches supprimées comprises. Aucun annuaire complet n'est
  // chargé pour afficher une liste déroulante.
  let orders;
  let restaurantOptions;

  try {
    [orders, restaurantOptions] = await Promise.all([
      getAdminOrders({
        status,
        restaurantId,
        from,
        to,
        page,
        perPage: 20,
      }),
      getAdminRestaurantOptions(restaurantSearch, restaurantId),
    ]);
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 403) {
      notFound();
    }

    throw error;
  }

  const paginationParams: Record<string, string> = {};

  if (status !== undefined) {
    paginationParams.status = status;
  }

  if (restaurantId !== undefined) {
    paginationParams.restaurant_id = String(restaurantId);
  }

  if (restaurantSearch !== undefined) {
    paginationParams.restaurant_q = restaurantSearch;
  }

  if (from !== undefined) {
    paginationParams.from = from;
  }

  if (to !== undefined) {
    paginationParams.to = to;
  }

  return (
    <main className="container flex flex-col gap-6 py-8 md:py-12">
      <header className="flex flex-col gap-2">
        <p className="text-xs font-bold uppercase tracking-[0.16em] text-secondary">
          {t("eyebrow")}
        </p>
        <h1 className="font-display text-3xl font-extrabold leading-tight text-foreground sm:text-4xl">
          {t("title")}
        </h1>
        <p className="max-w-3xl text-sm leading-relaxed text-muted-foreground">
          {t("intro")}
        </p>
        <p className="max-w-3xl border-l-2 border-primary pl-3 text-sm leading-relaxed text-foreground">
          {t("read_only_notice")}
        </p>
      </header>

      <form
        method="get"
        action={`/${locale}/admin/commandes`}
        aria-labelledby="admin-orders-filters-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="admin-orders-filters-title"
          className="font-display text-xl font-bold text-foreground"
        >
          {t("filters_title")}
        </h2>
        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
            {t("filter_status_label")}
            <select
              name="status"
              defaultValue={status ?? ""}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              <option value="">{t("filter_status_all")}</option>
              {Array.from(ORDER_STATUSES).map((entry) => (
                <option key={entry} value={entry}>
                  {orderT(`status_${entry}`)}
                </option>
              ))}
            </select>
          </label>

          <div className="flex flex-col gap-1 text-sm font-semibold text-foreground sm:col-span-2">
            <label htmlFor="admin-orders-restaurant-q">
              {t("filter_restaurant_search_label")}
            </label>
            <input
              id="admin-orders-restaurant-q"
              type="search"
              name="restaurant_q"
              defaultValue={restaurantSearch ?? ""}
              maxLength={RESTAURANT_SEARCH_MAX_LENGTH}
              autoComplete="off"
              aria-describedby="admin-orders-restaurant-hint"
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
            <label
              htmlFor="admin-orders-restaurant-id"
              className="mt-2"
            >
              {t("filter_restaurant_label")}
            </label>
            <select
              id="admin-orders-restaurant-id"
              name="restaurant_id"
              defaultValue={restaurantId === undefined ? "" : String(restaurantId)}
              aria-describedby="admin-orders-restaurant-hint"
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              <option value="">{t("filter_restaurant_all")}</option>
              {restaurantOptions.map((restaurant) => (
                <option key={restaurant.id} value={restaurant.id}>
                  {restaurant.name}
                </option>
              ))}
            </select>
            <p
              id="admin-orders-restaurant-hint"
              role="status"
              className="text-xs font-normal text-muted-foreground"
            >
              {restaurantOptions.length >= RESTAURANT_OPTIONS_LIMIT
                ? t("filter_restaurant_truncated", {
                    limit: RESTAURANT_OPTIONS_LIMIT,
                  })
                : t("filter_restaurant_hint", {
                    count: restaurantOptions.length,
                  })}
            </p>
          </div>

          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
            {t("filter_from_label")}
            <input
              type="date"
              name="from"
              defaultValue={from ?? ""}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
          </label>

          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
            {t("filter_to_label")}
            <input
              type="date"
              name="to"
              defaultValue={to ?? ""}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
          </label>

          <div className="flex flex-wrap items-end gap-2">
            <button
              type="submit"
              className="inline-flex min-h-11 items-center border border-primary bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("filter_submit")}
            </button>
            {/* Ancre native : même route avec d'autres search params, cf.
                pagination.tsx et vercel/next.js#83386. */}
            <a
              href={`/${locale}/admin/commandes`}
              className="inline-flex min-h-11 items-center border border-border bg-background px-4 text-sm font-semibold text-foreground underline-offset-4 hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("filter_reset")}
            </a>
          </div>
        </div>
      </form>

      {orders.data.length === 0 ? (
        <section
          data-testid="admin-orders-empty"
          aria-labelledby="admin-orders-empty-title"
          className="border border-border bg-card p-6"
        >
          <h2
            id="admin-orders-empty-title"
            className="font-display text-2xl font-bold text-foreground"
          >
            {t("empty_title")}
          </h2>
          <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
            {t("empty_body")}
          </p>
          {/* Même exception que le filtre : navigation vers la route sans
              search params (pagination.tsx, vercel/next.js#83386). */}
          <a
            href={`/${locale}/admin/commandes`}
            className="mt-4 inline-flex min-h-11 items-center border border-border bg-background px-4 text-sm font-semibold text-foreground underline-offset-4 hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("empty_reset")}
          </a>
        </section>
      ) : (
        <div className="overflow-x-auto border border-border bg-card">
          <table
            data-testid="admin-orders-table"
            className="w-full min-w-[52rem] border-collapse text-left text-sm"
          >
            <caption className="sr-only">{t("table_caption")}</caption>
            <thead>
              <tr className="border-b border-border bg-muted/60">
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_reference")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_created")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_restaurant")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_type")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_status")}
                </th>
                <th scope="col" className="px-3 py-2 text-right font-bold">
                  {t("col_total")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_action")}
                </th>
              </tr>
            </thead>
            <tbody>
              {orders.data.map((order) => (
                <tr
                  key={order.id}
                  data-testid="admin-order-row"
                  data-order-id={order.id}
                  className="border-b border-border last:border-b-0"
                >
                  <td className="px-3 py-3">
                    <span className="font-mono text-xs font-bold text-foreground">
                      {order.reference}
                    </span>
                  </td>
                  <td className="whitespace-nowrap px-3 py-3 text-muted-foreground">
                    {formatDateTime(order.created_at, locale)}
                  </td>
                  <td className="px-3 py-3">{order.restaurant.name}</td>
                  <td className="px-3 py-3">
                    <span className="text-xs text-muted-foreground">
                      {order.is_guest ? t("guest") : t("account")}
                    </span>
                  </td>
                  <td className="px-3 py-3">
                    <span
                      className={`inline-flex min-h-8 items-center border px-2 text-xs font-bold ${ADMIN_ORDER_STATUS_CLASS[order.status]}`}
                    >
                      {orderT(`status_${order.status}`)}
                    </span>
                  </td>
                  <td className="whitespace-nowrap px-3 py-3 text-right font-semibold">
                    {formatPriceFcfa(order.total)}
                  </td>
                  <td className="px-3 py-3">
                    <Link
                      href={`/${locale}/admin/commandes/${order.id}`}
                      prefetch={false}
                      aria-label={t("detail_link_aria", {
                        reference: order.reference,
                      })}
                      className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                      {t("detail_link")}
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        meta={orders.meta}
        basePath={`/${locale}/admin/commandes`}
        params={paginationParams}
        prevLabel={t("pagination_prev")}
        nextLabel={t("pagination_next")}
        pageLabel={(current, pages) =>
          t("pagination_page", { page: current, pages })
        }
      />
    </main>
  );
}
