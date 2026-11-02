import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import type { RestaurateurScreenResponse } from "@nudf/shared-types";
import { ApiClientError } from "@/lib/api-client";
import { getRestaurateurScreen } from "@/lib/restaurateur";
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
  params: { locale: string };
}): Promise<Metadata> {
  const t = await getTranslations({
    locale: params.locale,
    namespace: "Restaurateur",
  });

  return {
    title: `${t("screen_title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

interface RestaurateurPageProps {
  params: { locale: string; slug: string };
  searchParams: Record<string, string | string[] | undefined>;
}

function first(value: string | string[] | undefined): string | undefined {
  return Array.isArray(value) ? value[0] : value;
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
  const expires = first(searchParams.expires);
  const signature = first(searchParams.signature);

  if (expires === undefined || signature === undefined) {
    return <RestaurateurLinkError locale={params.locale} />;
  }

  let screen: RestaurateurScreenResponse;
  try {
    screen = await getRestaurateurScreen(params.slug, { expires, signature });
  } catch (error) {
    if (
      error instanceof ApiClientError &&
      (error.status === 403 || error.status === 404)
    ) {
      return <RestaurateurLinkError locale={params.locale} />;
    }
    throw error;
  }

  return <RestaurateurScreen locale={params.locale} screen={screen} />;
}
