import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import type { Order } from "@nudf/shared-types";
import { AuthShell } from "@/components/auth/auth-shell";
import { LogoutButton } from "@/components/auth/logout-button";
import { OrderSummary } from "@/components/orders/order-summary";
import { PaymentPendingPanel } from "@/components/orders/payment-pending";
import { ApiClientError } from "@/lib/api-error";
import { homePathFor } from "@/lib/account-route";
import { getSessionUser } from "@/lib/auth-server";
import { getMyClientOrder } from "@/lib/client-account-server";
import { isOrderPaid } from "@/lib/order-status";
import { ClientCancelOrder } from "./client-cancel-order";

interface ClientOrderPageProps {
  params: Promise<{ locale: string; reference: string }>;
}

export async function generateMetadata({
  params,
}: ClientOrderPageProps): Promise<Metadata> {
  const { locale, reference } = await params;
  const t = await getTranslations({ locale, namespace: "Account" });

  return {
    title: `${t("order_title", { reference })} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Détail d'une commande du compte client (ticket #74).
 *
 * La référence est cherchée sous `client_id` de la session : la commande d'un
 * autre client ou une commande invitée répond 404, jamais un contenu partiel.
 */
export default async function ClientOrderPage({
  params,
}: ClientOrderPageProps): Promise<React.JSX.Element> {
  const { locale, reference } = await params;
  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "client") {
    redirect(homePathFor(user, locale));
  }

  let order: Order;

  try {
    order = await getMyClientOrder(reference);
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 404) {
      notFound();
    }

    throw error;
  }

  const t = await getTranslations({ locale, namespace: "Account" });

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("order_title", { reference: order.reference })}
      intro={t("order_intro")}
      footer={<LogoutButton />}
      width="wide"
    >
      <div className="flex flex-col gap-6">
        <Link
          href={`/${locale}/compte`}
          className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("order_back")}
        </Link>

        <OrderSummary order={order} locale={locale} />
        {order.payment_method === "mobile_money" &&
        !isOrderPaid(order) &&
        order.status !== "cancelled" ? (
          <PaymentPendingPanel order={order} />
        ) : null}
        <ClientCancelOrder order={order} />
      </div>
    </AuthShell>
  );
}
