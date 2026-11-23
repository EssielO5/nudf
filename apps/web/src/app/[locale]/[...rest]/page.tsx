import { notFound } from "next/navigation";

/**
 * Chemin inconnu sous une locale (#53) : rend la 404 applicative, dynamique et
 * donc couverte par la nonce CSP, au lieu de la 404 globale prérendue de Next
 * dont les scripts inline seraient bloqués. Le statut reste 404 (notFound).
 */
export default function CatchAllNotFound(): React.JSX.Element {
  notFound();
}
