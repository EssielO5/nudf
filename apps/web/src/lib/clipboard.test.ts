import { afterEach, describe, expect, it, vi } from "vitest";
import { copyText } from "@/lib/clipboard";

/**
 * Copie de la référence (ticket #76).
 *
 * L'API asynchrone est le chemin normal, autorisé par la Permissions-Policy.
 * Le repli zone texte garde les navigateurs qui la refusent. Aucun des deux
 * chemins ne lit le presse-papiers ni n'interprète le texte comme du HTML.
 */
describe("copyText", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("refuse proprement sans DOM", async () => {
    await expect(copyText("NUD-20261127-ABCDEFGHIJ")).resolves.toBe(false);
  });

  it("utilise l'API asynchrone quand elle répond", async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    vi.stubGlobal("document", {});
    vi.stubGlobal("navigator", { clipboard: { writeText } });

    await expect(copyText("NUD-20261127-ABCDEFGHIJ")).resolves.toBe(true);
    expect(writeText).toHaveBeenCalledWith("NUD-20261127-ABCDEFGHIJ");
  });

  it("retombe sur la zone texte quand l'API asynchrone échoue", async () => {
    const area = {
      value: "",
      setAttribute: vi.fn(),
      style: {},
      select: vi.fn(),
      remove: vi.fn(),
    };
    const appendChild = vi.fn();
    const execCommand = vi.fn(() => true);

    vi.stubGlobal("document", {
      activeElement: null,
      body: { appendChild },
      createElement: vi.fn(() => area),
      execCommand,
    });
    vi.stubGlobal("navigator", {
      clipboard: {
        writeText: vi.fn().mockRejectedValue(new Error("blocked")),
      },
    });

    await expect(copyText("NUD-20261127-ABCDEFGHIJ")).resolves.toBe(true);
    expect(area.value).toBe("NUD-20261127-ABCDEFGHIJ");
    expect(appendChild).toHaveBeenCalledWith(area);
    expect(area.select).toHaveBeenCalled();
    expect(execCommand).toHaveBeenCalledWith("copy");
    expect(area.remove).toHaveBeenCalled();
  });

  it("échoue proprement quand le repli échoue aussi", async () => {
    const area = {
      value: "",
      setAttribute: vi.fn(),
      style: {},
      select: vi.fn(),
      remove: vi.fn(),
    };

    vi.stubGlobal("document", {
      activeElement: null,
      body: { appendChild: vi.fn() },
      createElement: vi.fn(() => area),
      execCommand: vi.fn(() => false),
    });
    vi.stubGlobal("navigator", {
      clipboard: {
        writeText: vi.fn().mockRejectedValue(new Error("blocked")),
      },
    });

    await expect(copyText("NUD-20261127-ABCDEFGHIJ")).resolves.toBe(false);
    expect(area.remove).toHaveBeenCalled();
  });
});
