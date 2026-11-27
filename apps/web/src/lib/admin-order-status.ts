import type { OrderStatus } from "@nudf/shared-types";

/**
 * Tonalité visuelle des statuts dans le back-office admin (ticket #75).
 *
 * Même vocabulaire de couleurs que la liste du restaurant : la position dans
 * le cycle se lit de la même façon sur les deux écrans. Le filet et le fond
 * restent des classes Tailwind statiques pour que la purge les conserve.
 */
export const ADMIN_ORDER_STATUS_CLASS: Record<OrderStatus, string> = {
  pending: "border-accent bg-accent/20 text-foreground",
  confirmed: "border-primary/50 bg-primary/10 text-primary",
  preparing: "border-primary/50 bg-primary/10 text-primary",
  ready: "border-primary bg-primary/15 text-primary",
  delivered: "border-border bg-muted text-muted-foreground",
  cancelled: "border-destructive/40 bg-destructive/10 text-destructive",
};
