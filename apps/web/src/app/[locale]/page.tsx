import { getTranslations } from "next-intl/server";
import { GeoSearch } from "@/components/geo-search";

export default async function HomePage(): Promise<React.JSX.Element> {
  const t = await getTranslations("Home");

  return (
    <main className="container flex min-h-screen flex-col items-center justify-center gap-6 py-16">
      <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">
        {t("title")}
      </h1>
      <p className="max-w-prose text-center text-muted-foreground">
        {t("subtitle")}
      </p>
      <GeoSearch />
    </main>
  );
}
