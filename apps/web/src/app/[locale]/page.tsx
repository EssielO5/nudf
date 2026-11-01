import Image from "next/image";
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
import { formatPriceFcfa } from "@/lib/format";

interface Proof {
  title: string;
  text: string;
  link?: React.JSX.Element | null;
}

// L'accueil reflète la fraîcheur au moment de la visite et n'appelle jamais
// l'API pendant `next build` (CI sans API). Il reste rendu côté serveur (SEO).
export const dynamic = "force-dynamic";

export default async function HomePage({
  params,
}: {
  params: { locale: string };
}): Promise<React.JSX.Element> {
  const { locale } = params;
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
  // Aucun nom, prix ou date n'est inventé quand l'API est absente ou vide.
  const featured = spotlight?.featured ?? null;
  // Premier plat retenu par la règle du lib (plats mis en avant d'abord).
  const firstDish =
    featured !== null ? (featured.dishes[0] ?? null) : null;
  const verifiedDate =
    featured !== null && featured.restaurant.freshness_days !== null
      ? t("verified_date", { days: featured.restaurant.freshness_days })
      : null;
  const place =
    featured !== null
      ? [featured.restaurant.city, featured.restaurant.address]
          .filter(
            (value): value is string =>
              value !== null && value.trim() !== "",
          )
          .join(", ")
      : "";

  const proofs: Proof[] = [
    {
      title: t("preuve1_title"),
      text:
        featured !== null &&
        firstDish !== null &&
        verifiedDate !== null
          ? t("preuve1_data", {
              restaurant: featured.restaurant.name,
              dish: firstDish.name,
              price: formatPriceFcfa(firstDish.price),
              date: verifiedDate,
            })
          : t("preuve1_fallback"),
    },
    {
      title: t("preuve2_title"),
      text:
        featured !== null && verifiedDate !== null
          ? t("preuve2_data", {
              restaurant: featured.restaurant.name,
              date: verifiedDate,
            })
          : t("preuve2_fallback"),
    },
    {
      title: t("preuve3_title"),
      text:
        featured !== null && place !== ""
          ? t("preuve3_data", {
              restaurant: featured.restaurant.name,
              place,
              contact:
                featured.restaurant.phone !== null &&
                featured.restaurant.phone.trim() !== ""
                  ? t("preuve3_contact_phone", {
                      phone: featured.restaurant.phone,
                    })
                  : t("preuve3_contact_none"),
            })
          : t("preuve3_fallback"),
      link:
        featured !== null ? (
          <a
            href={`/${locale}/restaurants/${featured.restaurant.slug}`}
            className="mt-2 inline-flex min-h-11 items-center text-sm font-bold text-secondary underline underline-offset-4"
          >
            {t("preuve3_link")}
          </a>
        ) : null,
    },
  ];

  let featuredCard: React.JSX.Element | null = null;
  if (spotlight !== null) {
    if (spotlight.freshMenuCount === 0) {
      featuredCard = <FeaturedRestaurantEmpty locale={params.locale} />;
    } else if (spotlight.featured !== null) {
      featuredCard = (
        <FeaturedRestaurantCard
          featured={spotlight.featured}
          locale={params.locale}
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
        className="container grid gap-8 border-t border-border py-12 md:grid-cols-[1fr_1fr] md:gap-16 md:py-16"
      >
        <h2 className="max-w-md font-display text-4xl font-bold leading-none sm:text-5xl">
          {t("preuve_heading")}
        </h2>
        <div className="flex flex-col">
          <ol>
            {proofs.map((proof, index) => (
              <li
                key={proof.title}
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
                  {proof.link}
                </div>
              </li>
            ))}
          </ol>
          <div className="flex flex-col items-start gap-4 pt-6">
            <a
              href={`/${locale}/restaurants?fresh=1`}
              className="inline-flex min-h-11 items-center bg-primary px-5 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/85"
            >
              {t("cta_fresh")}
            </a>
            <a
              href={`/${locale}/restaurants`}
              className="inline-flex min-h-11 items-center text-sm font-bold text-secondary underline underline-offset-4"
            >
              {t("cta_all")}
            </a>
          </div>
        </div>
      </section>
    </main>
  );
}
