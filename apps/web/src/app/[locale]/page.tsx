import Image from "next/image";
import Link from "next/link";
import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import {
  getHomeSpotlight,
  type HomeSpotlight,
} from "@/lib/featured-restaurant";
import {
  FeaturedRestaurantCard,
  FeaturedRestaurantEmpty,
} from "@/components/featured-restaurant-card";
import { GeoSearch } from "@/components/geo-search";
import { buildProofData } from "@/lib/proof";
import { absoluteUrl } from "@/lib/seo";

// L'accueil reflète la fraîcheur au moment de la visite et n'appelle jamais
// l'API pendant `next build` (CI sans API). Il reste rendu côté serveur (SEO).
export const dynamic = "force-dynamic";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Home" });
  const title = t("title");
  const description = t("subtitle");
  const canonical = absoluteUrl(`/${locale}`);

  return {
    title,
    description,
    alternates: { canonical },
    openGraph: {
      title,
      description,
      url: canonical,
      siteName: "Nùdutin",
      type: "website",
      locale: "fr_FR",
    },
  };
}

export default async function HomePage({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<React.JSX.Element> {
  const { locale } = await params;
  const t = await getTranslations("Home");

  let spotlight: HomeSpotlight | null = null;
  try {
    spotlight = await getHomeSpotlight();
  } catch (error) {
    // API indisponible : hero et recherche restent, la preuve chiffrée
    // disparaît sans inventer de valeur. Le journal garde la cause visible.
    console.error("Accueil : menus vérifiés indisponibles", error);
    spotlight = null;
  }

  // La preuve en 3 temps (#30) : les trois preuves mordent sur les données du
  // restaurant vedette quand elles existent, copie générique honnête sinon.
  // Aucun nom, prix, date ou horaire n'est inventé quand l'API est absente.
  const proofs = buildProofData(spotlight?.featured ?? null, {
    t: (key, values) => t(key, values),
    now: new Date(),
  });

  let featuredCard: React.JSX.Element | null = null;
  if (spotlight !== null) {
    if (spotlight.freshMenuCount === 0) {
      featuredCard = <FeaturedRestaurantEmpty locale={locale} />;
    } else if (spotlight.featured !== null) {
      featuredCard = (
        <FeaturedRestaurantCard
          featured={spotlight.featured}
          locale={locale}
        />
      );
    }
  }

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
          <div className="min-w-0">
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
            {spotlight === null ? (
              <p className="mt-4 flex items-center gap-2 text-sm text-primary-foreground/75">
                <span className="h-2 w-2 rounded-full bg-accent" aria-hidden="true" />
                {t("menus_unavailable")}
              </p>
            ) : (
              <p
                data-testid="fresh-counter"
                className="mt-4 flex items-center gap-2 text-sm text-primary-foreground/75"
              >
                <span className="h-2 w-2 rounded-full bg-accent" aria-hidden="true" />
                {t("fresh_counter", { count: spotlight.freshMenuCount })}
              </p>
            )}
          </div>

          {featuredCard}
        </div>
      </section>

      <section
        id="preuve"
        aria-label={t("preuve_title")}
        className="scroll-mt-20 border-t border-border"
      >
        <div className="container grid gap-10 py-12 md:grid-cols-[minmax(0,0.82fr)_minmax(0,1.18fr)] md:items-start md:gap-14 md:py-20">
          <div className="flex min-w-0 flex-col gap-7">
            <h2 className="max-w-md font-display text-4xl font-bold leading-none sm:text-5xl">
              {t("preuve_heading")}
            </h2>
            <div
              aria-hidden="true"
              className="h-1.5 w-16 bg-accent"
            />
            <div data-reveal>
              <figure
                data-testid="proof-photo"
                className="relative -rotate-1 border border-border bg-card p-2 shadow-[0_18px_40px_rgba(9,52,40,.16)]"
              >
                <div className="relative aspect-[4/3] overflow-hidden bg-primary">
                  <Image
                    src="/images/restaurants/le-teranga.jpg"
                    alt={t("preuve_photo_alt")}
                    fill
                    sizes="(max-width: 768px) calc(100vw - 4rem), 520px"
                    className="object-cover"
                  />
                </div>
                <figcaption className="mt-2 text-xs text-muted-foreground">
                  {t("preuve_photo_caption")}
                </figcaption>
              </figure>
            </div>
          </div>

          <div className="flex min-w-0 flex-col">
            <ol>
              {proofs.map((proof, index) => (
                <li
                  key={proof.title}
                  data-reveal
                  className="grid grid-cols-[2rem_1fr] gap-4 border-b border-border py-4 last:border-b-0"
                >
                  <span className="font-display text-lg font-bold text-secondary">
                    0{index + 1}
                  </span>
                  <div>
                    <h3 className="font-display text-lg font-bold leading-tight">
                      {proof.title}
                    </h3>
                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                      {proof.text}
                    </p>
                    {proof.detailSlug !== null ? (
                      <Link
                        href={`/${locale}/restaurants/${proof.detailSlug}`}
                        className="mt-2 inline-flex min-h-11 items-center text-sm font-bold text-secondary underline underline-offset-4"
                      >
                        {t("preuve3_link")}
                      </Link>
                    ) : null}
                  </div>
                </li>
              ))}
            </ol>
            <div className="flex flex-col items-start gap-4 pt-6">
              <Link
                href={`/${locale}/restaurants?fresh=1`}
                className="inline-flex min-h-11 items-center bg-primary px-5 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/85"
              >
                {t("cta_fresh")}
              </Link>
              <Link
                href={`/${locale}/restaurants`}
                className="inline-flex min-h-11 items-center text-sm font-bold text-secondary underline underline-offset-4"
              >
                {t("cta_all")}
              </Link>
            </div>
          </div>
        </div>
      </section>
    </main>
  );
}
