import { getTranslations } from "next-intl/server";
import { GeoSearch } from "@/components/geo-search";

export default async function HomePage(): Promise<React.JSX.Element> {
  const t = await getTranslations("Home");
  const steps = [
    { title: t("how1_title"), text: t("how1_text") },
    { title: t("how2_title"), text: t("how2_text") },
    { title: t("how3_title"), text: t("how3_text") },
  ];

  return (
    <main className="container flex min-h-screen flex-col items-center gap-12 py-16">
      <section className="flex w-full flex-col items-center gap-6 rounded-2xl bg-secondary/60 px-6 py-16 text-center">
        <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">
          {t("title")}
        </h1>
        <p className="max-w-prose text-muted-foreground">{t("subtitle")}</p>
        <GeoSearch />
      </section>
      <section
        aria-label={t("how_title")}
        className="flex w-full flex-col items-center gap-6"
      >
        <h2 className="text-2xl font-bold tracking-tight">{t("how_title")}</h2>
        <div className="grid w-full gap-4 sm:grid-cols-3">
          {steps.map((step, index) => (
            <div
              key={step.title}
              className="flex flex-col gap-2 rounded-lg border bg-card p-6 text-card-foreground"
            >
              <p
                aria-hidden
                className="flex h-10 w-10 items-center justify-center rounded-full bg-primary text-lg font-bold text-primary-foreground"
              >
                {index + 1}
              </p>
              <h3 className="font-semibold">{step.title}</h3>
              <p className="text-sm text-muted-foreground">{step.text}</p>
            </div>
          ))}
        </div>
      </section>
    </main>
  );
}
