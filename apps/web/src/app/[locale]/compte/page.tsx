import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import type { ClientOrderListResponse } from "@nudf/shared-types";
import { AuthShell } from "@/components/auth/auth-shell";
import { LogoutButton } from "@/components/auth/logout-button";
import { homePathFor } from "@/lib/account-route";
import { getSessionUser } from "@/lib/auth-server";
import { getMyClientOrders } from "@/lib/client-account-server";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";
import { ClientProfileForm } from "./client-profile-form";

interface AccountPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ page?: string | string[] }>;
}

export async function generateMetadata({
  params,
}: AccountPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Account" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Compte client (ticket #74, ADR-030).
 *
 * Le serveur lit la session et n'affiche que les commandes du compte. Un
 * restaurateur ou un admin est renvoyé vers son espace ; un visiteur vers la
 * connexion. L'historique est paginé par 20.
 */
export default async function AccountPage({
  params,
  searchParams,
}: AccountPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const query = await searchParams;
  const requestedPage = Number.parseInt(
    typeof query.page === "string" ? query.page : "1",
    10,
  );
  const page =
    Number.isFinite(requestedPage) && requestedPage >= 1 ? requestedPage : 1;

  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "client") {
    redirect(homePathFor(user, locale));
  }

  const t = await getTranslations({ locale, namespace: "Account" });
  const orderT = await getTranslations({ locale, namespace: "Order" });

  let orders: ClientOrderListResponse | null = null;

  try {
    orders = await getMyClientOrders({ page, per_page: 20 });
  } catch {
    // Le profil reste utilisable : l'historique affiche un message local.
  }

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("title")}
      intro={t("intro")}
      footer={<LogoutButton />}
      width="wide"
    >
      <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_340px]">
        <section aria-labelledby="account-orders-title" className="min-w-0">
          <h2
            id="account-orders-title"
            className="font-display text-2xl font-bold"
          >
            {t("orders_title")}
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            {t("orders_pending_note")}
          </p>

          {orders === null ? (
            <p
              role="alert"
              className="mt-4 border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
            >
              {t("history_error")}
            </p>
          ) : orders.data.length === 0 ? (
            <div className="mt-4 border border-border bg-background p-5">
              <p className="font-semibold">{t("orders_empty")}</p>
              <p className="mt-1 text-sm text-muted-foreground">
                {t("orders_empty_hint")}
              </p>
              <Link
                href={`/${locale}/restaurants`}
                className="mt-4 inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
              >
                {t("find_restaurant")}
              </Link>
            </div>
          ) : (
            <>
              <ul className="mt-4 flex flex-col border-t border-border">
                {orders.data.map((order) => (
                  <li
                    key={order.reference}
                    data-testid="client-order-row"
                    className="flex flex-wrap items-start justify-between gap-3 border-b border-border py-4"
                  >
                    <div className="min-w-0">
                      <Link
                        href={`/${locale}/compte/commandes/${encodeURIComponent(order.reference)}`}
                        className="font-mono text-sm font-bold underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                      >
                        {order.reference}
                      </Link>
                      <p className="mt-1 text-sm text-muted-foreground">
                        {order.restaurant.name}
                      </p>
                      <p className="mt-0.5 text-xs text-muted-foreground">
                        {formatDateTime(order.created_at, locale)}
                      </p>
                    </div>
                    <div className="flex flex-col items-end gap-1 text-sm">
                      <span className="border border-primary px-2 py-0.5 text-xs font-bold text-primary">
                        {orderT(`status_${order.status}`)}
                      </span>
                      <span className="font-bold">
                        {formatPriceFcfa(order.total)}
                      </span>
                      <Link
                        href={`/${locale}/compte/commandes/${encodeURIComponent(order.reference)}`}
                        className="text-xs font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                      >
                        {t("view_order")}
                      </Link>
                    </div>
                  </li>
                ))}
              </ul>

              {orders.meta.last_page > 1 ? (
                <nav
                  aria-label={t("orders_title")}
                  className="mt-4 flex items-center justify-between gap-3 text-sm"
                >
                  <span className="text-muted-foreground">
                    {t("page_indicator", {
                      page: orders.meta.current_page,
                      total: orders.meta.last_page,
                    })}
                  </span>
                  <span className="flex gap-2">
                    {orders.meta.current_page > 1 ? (
                      <Link
                        href={`/${locale}/compte?page=${orders.meta.current_page - 1}`}
                        className="inline-flex min-h-11 items-center border border-border px-3 font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        {t("previous")}
                      </Link>
                    ) : null}
                    {orders.meta.current_page < orders.meta.last_page ? (
                      <Link
                        href={`/${locale}/compte?page=${orders.meta.current_page + 1}`}
                        className="inline-flex min-h-11 items-center border border-border px-3 font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        {t("next")}
                      </Link>
                    ) : null}
                  </span>
                </nav>
              ) : null}
            </>
          )}
        </section>

        <aside aria-labelledby="account-profile-title" className="min-w-0">
          <h2
            id="account-profile-title"
            className="font-display text-2xl font-bold"
          >
            {t("profile_title")}
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            {t("profile_hint")}
          </p>
          <div className="mt-4">
            <ClientProfileForm user={user} />
          </div>
        </aside>
      </div>
    </AuthShell>
  );
}
