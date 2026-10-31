import Image from "next/image";
import { getTranslations } from "next-intl/server";
import { GeoSearch } from "@/components/geo-search";

const EVENING_DISHES = [
  { name: "Amiwo poulet", price: "2 500 FCFA" },
  { name: "Garba revisité", price: "1 800 FCFA" },
  { name: "Poisson braisé + attiéké", price: "3 500 FCFA" },
  { name: "Ananas rôti au miel", price: "1 200 FCFA" },
] as const;

export default async function HomePage({
  params,
}: {
  params: { locale: string };
}): Promise<React.JSX.Element> {
  const t = await getTranslations("Home");
  const steps = [
    { title: t("how1_title"), text: t("how1_text") },
    { title: t("how2_title"), text: t("how2_text") },
    { title: t("how3_title"), text: t("how3_text") },
  ];

  return (
    <main className="flex flex-col">
      <section
        id="hero"
        className="relative overflow-hidden bg-primary text-primary-foreground"
      >
        <Image
          src="/images/maquis-hero.jpg"
          alt=""
          aria-hidden="true"
          fill
          priority
          sizes="100vw"
          className="object-cover"
        />
        <div
          aria-hidden="true"
          className="absolute inset-0"
          style={{
            background:
              "linear-gradient(90deg, rgba(9,52,40,.97) 0%, rgba(9,52,40,.9) 44%, rgba(9,52,40,.38) 78%, rgba(9,52,40,.62) 100%)",
          }}
        />
        <div className="container relative z-10 grid gap-10 py-14 md:grid-cols-[1.02fr_.98fr] md:items-center md:py-20">
          <div>
            <h1 className="max-w-2xl font-display text-5xl font-bold leading-[0.94] tracking-tight sm:text-6xl lg:text-7xl">
              {t("hero_title_1")}
              <br />
              <span className="text-accent">{t("hero_title_2")}</span>
            </h1>
            <p className="mt-5 max-w-xl text-lg leading-relaxed text-primary-foreground/80">
              {t("hero_subtitle")}
            </p>
            <div className="mt-7">
              <GeoSearch />
            </div>
            <p className="mt-4 flex items-center gap-2 text-sm text-primary-foreground/75">
              <span className="h-2 w-2 rounded-full bg-accent" aria-hidden="true" />
              {t("hero_note")}
            </p>
          </div>

          <aside
            data-testid="evening-menu"
            aria-label={`${t("evening_label")} — ${t("evening_title")}`}
            className="w-full max-w-sm justify-self-start bg-card p-2 text-card-foreground shadow-[0_24px_60px_rgba(9,52,40,.35)] md:justify-self-end"
          >
            <div className="border border-border/80 p-4">
              <div className="flex items-start justify-between gap-3 border-b border-border pb-3">
                <div>
                  <p className="text-[11px] font-bold uppercase tracking-[0.13em] text-secondary">
                    {t("evening_label")}
                  </p>
                  <h2 className="mt-1 font-display text-2xl font-bold leading-none">
                    {t("evening_title")}
                  </h2>
                </div>
                <span className="shrink-0 border border-secondary px-2 py-1 text-[11px] font-bold uppercase tracking-[0.08em] text-secondary">
                  Vérifié
                  <br />
                  il y a 2 j
                </span>
              </div>
              <div className="mt-2">
                {EVENING_DISHES.map((dish) => (
                  <div
                    key={dish.name}
                    className="flex items-baseline justify-between gap-4 border-b border-dashed border-border py-2 text-sm last:border-b-0"
                  >
                    <span className="font-semibold">{dish.name}</span>
                    <span className="shrink-0 text-muted-foreground">
                      {dish.price}
                    </span>
                  </div>
                ))}
              </div>
              <div className="mt-3 flex items-center justify-between gap-3 border-t border-border pt-3 text-xs text-muted-foreground">
                <span>{t("evening_distance")}</span>
                <a
                  href={`/${params.locale}/restaurants/le-palais-beninois`}
                  className="font-bold text-secondary underline underline-offset-4"
                >
                  {t("evening_link")}
                </a>
              </div>
            </div>
          </aside>
        </div>
      </section>

      <section
        id="comment"
        aria-label={t("how_title")}
        className="container grid gap-8 border-t border-border py-12 md:grid-cols-[1fr_1fr] md:gap-16 md:py-16"
      >
        <h2 className="max-w-md font-display text-4xl font-bold leading-none sm:text-5xl">
          {t("how_heading")}
        </h2>
        <div className="flex flex-col">
          {steps.map((step, index) => (
            <div
              key={step.title}
              className="grid grid-cols-[2rem_1fr] gap-4 border-b border-border py-4 last:border-b-0"
            >
              <span className="font-display text-lg font-bold text-secondary">
                0{index + 1}
              </span>
              <div>
                <h3 className="font-display text-lg font-bold leading-tight">
                  {step.title}
                </h3>
                <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                  {step.text}
                </p>
              </div>
            </div>
          ))}
        </div>
      </section>
    </main>
  );
}
