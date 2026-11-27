import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { CartScreen } from "@/app/[locale]/panier/cart-screen";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Cart" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false },
  };
}

export default async function CartPage({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<React.JSX.Element> {
  const { locale } = await params;

  return <CartScreen locale={locale} />;
}
