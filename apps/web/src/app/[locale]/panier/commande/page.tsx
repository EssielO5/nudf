import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { CheckoutScreen } from "@/app/[locale]/panier/commande/checkout-screen";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Checkout" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false },
  };
}

export default async function CheckoutPage({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<React.JSX.Element> {
  const { locale } = await params;

  return <CheckoutScreen locale={locale} />;
}
