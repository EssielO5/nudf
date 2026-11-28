/**
 * Copie d'une valeur texte courte (ticket #76).
 *
 * La Permissions-Policy autorise l'écriture du presse-papiers pour l'origine
 * (`clipboard-write=(self)`) et refuse sa lecture. L'API asynchrone est
 * utilisée en priorité, avec un repli zone texte et `document.execCommand`
 * pour les navigateurs qui ne l'exposent pas ou la refusent encore. Seul un
 * geste de l'utilisateur déclenche cet appel ; aucune lecture du
 * presse-papiers n'est faite.
 */
export async function copyText(text: string): Promise<boolean> {
  if (typeof document === "undefined") {
    return false;
  }

  if (
    typeof navigator !== "undefined" &&
    typeof navigator.clipboard?.writeText === "function"
  ) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      // Permission refusée, contexte non sécurisé ou API indisponible :
      // le repli reste borné à un geste utilisateur et au texte fourni.
    }
  }

  return legacyCopyText(text);
}

/** Repli historique, sans lecture du presse-papiers ni HTML interprété. */
function legacyCopyText(text: string): boolean {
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
