import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { ConfirmationScreen } from "@/app/[locale]/commandes/[reference]/confirmation-screen";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string; reference: string }>;
}): Promise<Metadata> {
  const { locale, reference } = await params;
  const t = await getTranslations({ locale, namespace: "Order" });

  return {
    title: `${t("confirmation_title")} ${reference} - Nùdutin`,
    robots: { index: false, follow: false },
  };
}

export default async function ConfirmationPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string; reference: string }>;
  searchParams: Promise<{ paiement?: string | string[] }>;
}): Promise<React.JSX.Element> {
  const { locale, reference } = await params;
  const query = await searchParams;

  return (
    <ConfirmationScreen
      locale={locale}
      reference={reference}
      paymentUnavailable={query.paiement === "indisponible"}
    />
  );
}
