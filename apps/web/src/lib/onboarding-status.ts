import type { RestaurantOnboardingStatus } from "@nudf/shared-types";

/**
 * Couleurs des statuts d'onboarding (ticket #60).
 *
 * Source unique partagée par l'écran restaurateur et le back-office admin :
 * les deux vues ne peuvent pas diverger sur le sens d'un statut.
 */
export const ONBOARDING_STATUS_TONE: Record<
  RestaurantOnboardingStatus,
  string
> = {
  pending: "border-accent bg-accent/15 text-foreground",
  approved: "border-primary bg-primary/10 text-primary",
  rejected: "border-destructive bg-destructive/10 text-destructive",
  suspended: "border-destructive bg-destructive/10 text-destructive",
};
