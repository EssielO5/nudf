import { expect, test } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";

/**
 * Journal d'erreurs admin (ticket #58).
 *
 * L'admin filtre le journal, ouvre une erreur dont tous les textes portent un
 * payload XSS, constate que le contexte et la trace sont masqués, puis les
 * révèle explicitement. Rien ne s'exécute. La fixture et ses traces d'audit
 * sont supprimées en fin de test.
 */

const ADMIN_EMAIL = "admin@demo.nudutin.test";
const XSS_MESSAGE = '<script>window.__errXss=1</script> boom';
const XSS_URL = 'https://x.test/?a=<img src=x onerror="window.__errXss=2">';
const XSS_TRACE = '#0 <script>window.__errXss=3</script>';
const XSS_REQUEST = JSON.stringify({
  method: "POST",
  body: { v: '<img src=x onerror="window.__errXss=4">' },
});

let token: string;
let errorId: number;
let startedAt: string;

test.describe.configure({ mode: "serial" });

test.beforeAll(() => {
  token = `${Date.now()}${Math.random().toString(16).slice(2, 6)}`;
  const type = `E2eXss${token}`;

  const output = runApiTinker(
    `$id = Illuminate\\Support\\Facades\\DB::table('error_events')->insertGetId([` +
      `'level' => 'critical', 'type' => ${JSON.stringify(type)}, 'exception' => 'RuntimeException', ` +
      `'message' => ${JSON.stringify(XSS_MESSAGE)}, 'file' => 'app/E2e.php', 'line' => 7, ` +
      `'trace' => ${JSON.stringify(XSS_TRACE)}, 'request' => ${JSON.stringify(XSS_REQUEST)}, ` +
      `'user_id' => null, 'url' => ${JSON.stringify(XSS_URL)}, 'request_id' => 'e2e-${token}', ` +
      `'fingerprint' => hash('sha256', ${JSON.stringify(token)}), 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now()]); ` +
      `echo json_encode(['id' => $id, 'now' => now()->toDateTimeString()]);`,
  );

  const parsed = JSON.parse(output) as { id: number; now: string };
  errorId = parsed.id;
  startedAt = parsed.now;
});

test.afterAll(() => {
  if (errorId === undefined) {
    return;
  }

  runApiTinker(
    "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'on', false)\"); " +
      `Illuminate\\Support\\Facades\\DB::table('audit_events')->where('subject_type', 'error_event')->where('subject_id', ${errorId})->delete(); ` +
      `Illuminate\\Support\\Facades\\DB::table('audit_events')->where('type', 'admin_error_events_listed')->where('occurred_at', '>=', ${JSON.stringify(startedAt)})->delete(); ` +
      "Illuminate\\Support\\Facades\\DB::statement(\"SELECT set_config('nudutin.audit_prune', 'off', false)\"); " +
      `Illuminate\\Support\\Facades\\DB::table('error_events')->where('id', ${errorId})->delete();`,
  );
});

test.beforeEach(() => {
  clearApiCache();
});

test("l'admin consulte une erreur piégée sans rien exécuter et révèle contexte et trace", async ({
  page,
}) => {
  const dialogs: string[] = [];
  page.on("dialog", async (dialog) => {
    dialogs.push(dialog.message());
    await dialog.dismiss();
  });

  await page.goto("/fr/auth/login");
  await page.getByLabel("Email ou téléphone").fill(ADMIN_EMAIL);
  await page.getByLabel("Mot de passe").fill("password");
  await page.getByRole("button", { name: "Se connecter" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurateur/);

  await page.getByRole("link", { name: "Ouvrir l'espace admin" }).click();
  await page.getByRole("link", { name: "Journal d'erreurs" }).click();
  await expect(page).toHaveURL(/\/fr\/admin\/erreurs$/);
  await expect(
    page.getByRole("heading", { level: 1, name: "Journal d'erreurs" }),
  ).toBeVisible();
  await expect(
    page.getByRole("table", { name: "Liste paginée des erreurs" }),
  ).toBeVisible();

  // Filtre par niveau, type puis recherche.
  await page.getByRole("combobox", { name: "Niveau" }).selectOption("critical");
  await page.getByLabel("Type", { exact: true }).fill(`E2eXss${token}`);
  await page.getByRole("button", { name: "Filtrer" }).click();
  await expect(page).toHaveURL(/level=critical/);

  const row = page.getByTestId("admin-error-row").filter({ hasText: "boom" });
  await expect(row).toHaveCount(1);
  // Le message est affiché comme texte, balise comprise.
  await expect(row).toContainText("<script>window.__errXss=1</script>");

  await row
    .getByRole("link", { name: `Ouvrir le détail de l'erreur ${errorId}` })
    .click();
  await expect(page).toHaveURL(new RegExp(`/fr/admin/erreurs/${errorId}$`));

  // Masqué par défaut : ni contexte ni trace dans la page.
  await expect(page.getByTestId("error-request")).toHaveCount(0);
  await expect(page.getByTestId("error-trace")).toHaveCount(0);
  await expect(page.locator("body")).not.toContainText("window.__errXss=3");
  await expect(page.getByTestId("error-message")).toHaveText(XSS_MESSAGE);
  await expect(page.getByTestId("error-url")).toHaveText(XSS_URL);

  // Aucune action de modification ni de suppression.
  await expect(page.getByRole("button", { name: /supprimer|effacer/i })).toHaveCount(0);

  // Révélation explicite.
  await page.getByRole("button", { name: "Révéler le contexte et la trace" }).click();
  await expect(page.getByTestId("error-trace")).toHaveText(XSS_TRACE);
  await expect(page.getByTestId("error-request")).toContainText(
    "window.__errXss=4",
  );
  await expect(page.getByRole("status")).toContainText("journalisée");

  // Rien ne s'est exécuté, rien n'a été injecté comme élément.
  const executed = await page.evaluate(
    () => (window as unknown as { __errXss?: number }).__errXss,
  );
  expect(executed).toBeUndefined();
  expect(dialogs).toEqual([]);
  await expect(page.locator("main img[src='x']")).toHaveCount(0);
  await expect(page.locator("main script")).toHaveCount(0);

  // La révélation est bien dans le journal d'audit.
  const audit = runApiTinker(
    `echo Illuminate\\Support\\Facades\\DB::table('audit_events')->where('type', 'admin_error_event_revealed')->where('subject_id', ${errorId})->count();`,
  );
  expect(audit.trim()).toBe("1");
});
