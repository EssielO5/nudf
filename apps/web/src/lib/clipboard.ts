/**
 * Copie d'une valeur texte courte (ticket #76).
 *
 * La Permissions-Policy du site refuse l'API asynchrone du presse-papiers
 * (`clipboard-write=()`), donc le chemin supporté est la zone texte temporaire
 * et `document.execCommand("copy")`. Seul un geste de l'utilisateur déclenche
 * cet appel ; aucune lecture du presse-papiers n'est faite.
 */
export function copyText(text: string): boolean {
  if (typeof document === "undefined") {
    return false;
  }

  const previous =
    typeof HTMLElement !== "undefined" &&
    document.activeElement instanceof HTMLElement
      ? document.activeElement
      : null;
  let area: HTMLTextAreaElement | null = null;

  try {
    area = document.createElement("textarea");
    area.value = text;
    area.setAttribute("readonly", "");
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();

    return document.execCommand("copy");
  } catch {
    return false;
  } finally {
    area?.remove();
    previous?.focus();
  }
}
