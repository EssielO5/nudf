/**
 * Les pages d'authentification sont toujours rendues à la demande : le
 * cookie de session et le jeton CSRF changent à chaque requête. Aucun cache
 * de route ni de service worker ne doit servir un formulaire périmé.
 */
export const dynamic = "force-dynamic";

export default function AuthLayout({
  children,
}: {
  children: React.ReactNode;
}): React.JSX.Element {
  return <>{children}</>;
}
