import type { ReactNode } from "react";

interface AuthShellProps {
  eyebrow: string;
  title: string;
  intro?: string;
  children: ReactNode;
  footer?: ReactNode;
  width?: "narrow" | "wide";
}

/**
 * Cadre commun des écrans d'authentification (ticket #59).
 *
 * Carte sable, bord net et accent hibiscus : la direction MAQUIS reste
 * reconnaissable, sans surcharger un formulaire mobile. `wide` laisse le
 * tableau de bord respirer sans élargir les formulaires d'authentification.
 */
export function AuthShell({
  eyebrow,
  title,
  intro,
  children,
  footer,
  width = "narrow",
}: AuthShellProps): React.JSX.Element {
  const widthClass = width === "wide" ? "max-w-4xl" : "max-w-md";

  return (
    <main className="container flex min-h-[calc(100vh-9rem)] items-center justify-center py-8 md:py-14">
      <section
        className={`w-full ${widthClass} border border-border bg-card p-5 shadow-[6px_6px_0_0_hsl(var(--primary))] sm:p-8`}
      >
        <p className="text-xs font-bold uppercase tracking-[0.16em] text-secondary">
          {eyebrow}
        </p>
        <h1 className="mt-2 font-display text-3xl font-extrabold leading-tight text-foreground">
          {title}
        </h1>
        {intro === undefined ? null : (
          <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
            {intro}
          </p>
        )}
        <div className="mt-6">{children}</div>
        {footer === undefined ? null : (
          <div className="mt-6 border-t border-border pt-4 text-sm text-muted-foreground">
            {footer}
          </div>
        )}
      </section>
    </main>
  );
}
