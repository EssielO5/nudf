/**
 * Squelette de chargement de la liste : il reprend la structure de la page
 * (titre, filtres, grille de cartes) et réserve assez de hauteur pour que le
 * pied de page reste sous la ligne de flottaison. Sans cela, le remplacement
 * du squelette par le contenu streamé déplace le pied de page visible et
 * compte comme un décalage de mise en page (CLS, Lighthouse mobile).
 */
export default function Loading(): React.JSX.Element {
  return (
    <main
      className="container flex flex-col gap-6 py-8"
      id="tables"
      aria-busy="true"
      aria-live="polite"
    >
      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div className="h-12 w-72 max-w-full animate-pulse rounded bg-muted" />
        <div className="h-4 w-56 max-w-full animate-pulse rounded bg-muted" />
      </div>
      <div className="h-[158px] animate-pulse border border-border bg-muted/50" />
      <div className="h-4 w-40 animate-pulse rounded bg-muted" />
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {[0, 1, 2, 3, 4, 5].map((index) => (
          <div key={index} className="border border-border bg-card">
            <div className="aspect-[4/3] animate-pulse bg-muted" />
            <div className="flex flex-col gap-2 p-4">
              <div className="h-6 w-2/3 animate-pulse rounded bg-muted" />
              <div className="h-4 w-1/2 animate-pulse rounded bg-muted" />
              <div className="h-4 w-1/3 animate-pulse rounded bg-muted" />
            </div>
          </div>
        ))}
      </div>
    </main>
  );
}
