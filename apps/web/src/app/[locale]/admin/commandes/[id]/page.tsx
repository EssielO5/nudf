import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import { ApiClientError } from "@/lib/api-client";
import { getAdminOrder } from "@/lib/admin-orders-server";
import { getSessionUser } from "@/lib/auth-server";
import { AdminOrderDetailScreen } from "./admin-order-detail";

interface AdminOrderDetailPageProps {
  params: Promise<{ locale: string; id: string }>;
}

export async function generateMetadata({
  params,
}: AdminOrderDetailPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "AdminOrders" });

  return {
    title: `${t("nav_orders")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Détail admin d'une commande (ticket #75).
 *
 * La page est réservée au rôle `admin` ; l'API applique le même contrôle, la
 * Policy et l'audit de chaque accès. Un identifiant inconnu répond 404 sans
 * révéler l'existence d'une commande.
 */
export default async function AdminOrderDetailPage({
  params,
}: AdminOrderDetailPageProps): Promise<React.JSX.Element> {
  const { locale, id } = await params;

  if (!/^\d+$/.test(id)) {
    notFound();
  }

  const orderId = Number(id);

  if (!Number.isSafeInteger(orderId) || orderId < 1) {
    notFound();
  }

  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "admin") {
    notFound();
  }

  let order;

  try {
    order = await getAdminOrder(orderId);
  } catch (error) {
    if (
      error instanceof ApiClientError &&
      (error.status === 403 || error.status === 404)
    ) {
      notFound();
    }

    throw error;
  }

  return <AdminOrderDetailScreen locale={locale} initial={order} />;
}
