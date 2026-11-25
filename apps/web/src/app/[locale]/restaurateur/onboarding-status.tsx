import Link from "next/link";
import { getTranslations } from "next-intl/server";
import type { RestaurantOnboarding } from "@nudf/shared-types";
import { formatLongDate } from "@/lib/format";
import { ONBOARDING_STATUS_TONE } from "@/lib/onboarding-status";

interface OnboardingStatusProps {
  locale: string;
  restaurant: RestaurantOnboarding;
}

/**
 * État de la demande d'un restaurant (ticket #60).
 *
 * Le restaurateur voit son statut, le motif communiqué par l'admin et, quand
 * la fiche est publiée, le lien vers sa page publique.
 */
export async function OnboardingStatus({
  locale,
  restaurant,
}: OnboardingStatusProps): Promise<React.JSX.Element> {
  const t = await getTranslations("Restaurateur");
  const statusLabels = await getTranslations("Onboarding");
  const submitted = formatLongDate(restaurant.created_at, locale);
  const reviewed = formatLongDate(restaurant.onboarding_reviewed_at, locale);
  const isPublic = restaurant.onboarding_status === "approved" && restaurant.is_active;

  return (
    <div
      className="flex flex-col gap-4"
      data-testid="onboarding-status"
      data-status={restaurant.onboarding_status}
    >
      <div className="border border-border bg-background p-4">
        <p className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
          {t("onboarding_status_label")}
        </p>
        <p
          className={`mt-2 inline-flex border px-2 py-1 text-sm font-bold ${ONBOARDING_STATUS_TONE[restaurant.onboarding_status]}`}
        >
          {statusLabels(`status_${restaurant.onboarding_status}`)}
        </p>
        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
          {t(`status_${restaurant.onboarding_status}_body`)}
        </p>
        {submitted === "" ? null : (
          <p className="mt-2 text-xs text-muted-foreground">
            {t("status_submitted", { date: submitted })}
          </p>
        )}
        {reviewed === "" ? null : (
          <p className="text-xs text-muted-foreground">
            {t("status_reviewed", { date: reviewed })}
          </p>
        )}
      </div>

      {restaurant.onboarding_reason === null ||
      restaurant.onboarding_reason.trim() === "" ? null : (
        <div className="border border-destructive/40 bg-destructive/5 p-4">
          <p className="text-xs font-bold uppercase tracking-[0.08em] text-destructive">
            {t("status_reason")}
          </p>
          <p className="mt-2 whitespace-pre-line text-sm leading-relaxed text-foreground">
            {restaurant.onboarding_reason}
          </p>
        </div>
      )}

      {isPublic ? (
        <Link
          href={`/${locale}/restaurants/${restaurant.slug}`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("status_public_link")}
        </Link>
      ) : (
        <p className="border border-border bg-background p-3 text-sm leading-relaxed text-muted-foreground">
          {t("status_not_public")}
        </p>
      )}

      <dl className="divide-y divide-border border border-border">
        <div className="flex items-baseline justify-between gap-4 p-3">
          <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
            {t("onboarding_summary_name")}
          </dt>
          <dd className="text-right text-sm font-semibold text-foreground">
            {restaurant.name}
          </dd>
        </div>
        <div className="flex items-baseline justify-between gap-4 p-3">
          <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
            {t("onboarding_summary_city")}
          </dt>
          <dd className="text-right text-sm font-semibold text-foreground">
            {restaurant.city ?? t("onboarding_missing")}
          </dd>
        </div>
        <div className="flex items-baseline justify-between gap-4 p-3">
          <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
            {t("onboarding_summary_cuisine")}
          </dt>
          <dd className="text-right text-sm font-semibold text-foreground">
            {restaurant.cuisine_type ?? t("onboarding_missing")}
          </dd>
        </div>
      </dl>
    </div>
  );
}
