import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import type { Dish } from "@nudf/shared-types";
import { MenuDishList } from "@/components/menu/menu-dish-list";

/**
 * Sécurité du rendu des plats (#50) : tout contenu public est du texte, jamais
 * du HTML. React l'échappe ; ce test verrouille l'absence de
 * `dangerouslySetInnerHTML` dans le chemin d'affichage.
 */
describe("MenuDishList", () => {
  const dish = (overrides: Partial<Dish>): Dish => ({
    id: 1,
    name: "Amiwo",
    description: null,
    price: 250000,
    image: null,
    ingredients: ["Maïs"],
    allergens: [],
    is_available: true,
    is_featured: false,
    preparation_time: 20,
    ...overrides,
  });

  it("affiche une balise HTML comme du texte échappé", () => {
    const html = renderToStaticMarkup(
      createElement(MenuDishList, {
        dishes: [
          dish({
            name: '<script>alert("xss")</script>',
            description: '<img src=x onerror="window.__xss=1">',
            allergens: ["gluten"],
          }),
        ],
        unavailableLabel: "Indisponible",
        allergensLabel: "Allergènes",
      }),
    );

    expect(html).toContain("&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;");
    expect(html).toContain(
      "&lt;img src=x onerror=&quot;window.__xss=1&quot;&gt;",
    );
    expect(html).toContain("Allergènes : gluten");
    expect(html).not.toContain("<script>alert");
    expect(html).not.toContain("<img src=x");
  });

  it("garde un contenu long en texte, sans troncature ni HTML", () => {
    const longWord = "A".repeat(400);

    const html = renderToStaticMarkup(
      createElement(MenuDishList, {
        dishes: [dish({ name: longWord })],
        unavailableLabel: "Indisponible",
        allergensLabel: "Allergènes",
      }),
    );

    expect(html).toContain(longWord);
    expect(html).toContain("break-words");
  });
});
