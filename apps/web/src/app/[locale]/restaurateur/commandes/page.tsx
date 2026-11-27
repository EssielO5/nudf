import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import type { OrderStatus } from "@nudf/shared-types";
import { AuthShell } from "@/components/auth/auth-shell";
import { LogoutButton } from "@/components/auth/logout-button";
import { getSessionUser } from "@/lib/auth-server";
import { getMyOrders } from "@/lib/restaurant-orders-server";
import { RestaurantOrders } from "./restaurant-orders";

interface OrdersPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ status?: string | string[] }>;
}

const ORDER_STATUSES = new Set([
  "pending",
  "confirmed",
  "preparing",
  "ready",
  "delivered",
  "cancelled",
]);

export async function generateMetadata({
  params,
}: OrdersPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Restaurateur" });

  return {
    title: `${t("orders_page_title")} - Nùdutin`,
    robots: { index: false, follow: false },
  };
}

/**
 * Écran de gestion des commandes du restaurant (ticket #73).
 *
 * La page est réservée au rôle `restaurant` vérifié ; l'API applique le même
 * contrôle. Le serveur charge les dernières commandes avec la session du
 * restaurateur, jamais avec un identifiant de restaurant dans l'URL.
 */
export default async function RestaurantOrdersPage({
  params,
  searchParams,
}: OrdersPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const query = await searchParams;
  const requestedStatus =
    typeof query.status === "string" ? query.status : "";
  const selectedStatus: "all" | OrderStatus = ORDER_STATUSES.has(
    requestedStatus,
  )
    ? (requestedStatus as OrderStatus)
    : "all";

  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "restaurant") {
    redirect(`/${locale}/restaurateur`);
  }

  if (!user.email_verified) {
    redirect(`/${locale}/restaurateur`);
  }

  const t = await getTranslations({ locale, namespace: "Restaurateur" });
  const orders = await getMyOrders({
    status: selectedStatus === "all" ? undefined : selectedStatus,
    per_page: 50,
  });


  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("orders_page_title")}
      intro={t("orders_page_intro")}
      footer={<LogoutButton />}
      width="wide"
    >
      <div className="flex flex-col gap-6">
        <Link
          href={`/${locale}/restaurateur`}
          className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("orders_back_dashboard")}
        </Link>

        <RestaurantOrders
          key={selectedStatus}
          locale={locale}
          initialOrders={orders.data}
          selectedStatus={selectedStatus}
        />

        {orders.meta.total > orders.data.length ? (
          <p className="text-xs leading-relaxed text-muted-foreground">
            {t("orders_truncated", {
              total: orders.meta.total,
              shown: orders.data.length,
            })}
          </p>
        ) : null}
      </div>
    </AuthShell>
  );
}
