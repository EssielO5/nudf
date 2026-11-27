import type { AuthUser } from "@nudf/shared-types";

/**
 * Destination d'un compte après connexion (tickets #59 et #74).
 *
 * Le rôle est tranché côté serveur ; ce module ne fait que choisir l'écran.
 * Un client va sur son compte, un admin sur le back-office, un restaurateur
 * sur son espace (ou la vérification d'email).
 */
export function homePathFor(user: AuthUser, locale: string): string {
  if (user.role === "client") {
    return `/${locale}/compte`;
  }

  if (user.role === "admin") {
    // L'admin conserve son point d'entrée historique, qui mène au back-office.
    return `/${locale}/restaurateur`;
  }

  return user.email_verified
    ? `/${locale}/restaurateur`
    : `/${locale}/auth/verify-email?status=pending`;
}
