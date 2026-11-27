import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { OrderLookup } from "@/components/orders/order-lookup";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Order" });

  return {
    title: `${t("lookup_title")} - Nùdutin`,
    robots: { index: false, follow: false },
  };
}

export default async function TrackPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ reference?: string | string[] }>;
}): Promise<React.JSX.Element> {
  const { locale } = await params;
  const query = await searchParams;
  const t = await getTranslations({ locale, namespace: "Order" });
  const reference =
    typeof query.reference === "string" ? query.reference.slice(0, 40) : "";

  return (
    <main className="container py-10">
      <h1 className="font-display text-4xl font-extrabold">
        {t("lookup_title")}
      </h1>
      <div className="mt-6">
        <OrderLookup locale={locale} initialReference={reference} />
      </div>
    </main>
  );
}
