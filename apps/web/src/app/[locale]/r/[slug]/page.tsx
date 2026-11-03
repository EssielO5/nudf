import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import type { RestaurateurScreenResponse } from "@nudf/shared-types";
import { ApiClientError } from "@/lib/api-client";
import { getRestaurateurScreen } from "@/lib/restaurateur";
import { firstQuery } from "@/lib/search-params";
import { RestaurateurLinkError } from "./restaurateur-link-error";
import { RestaurateurScreen } from "./restaurateur-screen";

export const dynamic = "force-dynamic";

// Le lien magique est un secret porteur : aucune lecture API de cette route ne
// doit servir une réponse mise en cache (ADR-010, US 40).
export const fetchCache = "force-no-store";

/**
 * L'écran est un espace privé ouvert par un lien porteur : jamais indexé, pas
 * de referrer vers l'extérieur, pas de cache de route (US 27, 40).
 */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({
    locale,
    namespace: "Restaurateur",
  });

  return {
    title: `${t("screen_title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

interface RestaurateurPageProps {
  params: Promise<{ locale: string; slug: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}

/**
 * Écran restaurateur (#34), ouvert par le lien magique web produit par
 * `restaurant:link` : `/fr/r/{slug}?expires=…&signature=…`.
 *
 * La page transmet la signature et l'expiration de la route de lecture API
 * (ticket #33). Un 403 (lien expiré, invalide ou sans expiration) ou un 404
 * (restaurant inconnu) affiche l'état d'erreur sans donnée inventée ; les
 * autres échecs remontent à `error.tsx`, qui propose de réessayer.
 */
export default async function RestaurateurPage({
  params,
  searchParams,
}: RestaurateurPageProps): Promise<React.JSX.Element> {
  const [resolvedParams, resolvedSearchParams] = await Promise.all([
    params,
    searchParams,
  ]);
  const expires = firstQuery(resolvedSearchParams.expires);
  const signature = firstQuery(resolvedSearchParams.signature);

  if (expires === undefined || signature === undefined) {
    return <RestaurateurLinkError locale={resolvedParams.locale} />;
  }

  let screen: RestaurateurScreenResponse;
  try {
    screen = await getRestaurateurScreen(resolvedParams.slug, {
      expires,
      signature,
    });
  } catch (error) {
    if (
      error instanceof ApiClientError &&
      (error.status === 403 || error.status === 404)
    ) {
      return <RestaurateurLinkError locale={resolvedParams.locale} />;
    }
    throw error;
  }

  return (
    <RestaurateurScreen locale={resolvedParams.locale} screen={screen} />
  );
}
