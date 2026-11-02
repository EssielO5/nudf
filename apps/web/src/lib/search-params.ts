/**
 * Valeur utile d'un paramètre de requête Next.js : la première quand la clé
 * est répétée (`?a=1&a=2`), `undefined` quand elle est absente.
 */
export function firstQuery(
  value: string | string[] | undefined,
): string | undefined {
  return Array.isArray(value) ? value[0] : value;
}
