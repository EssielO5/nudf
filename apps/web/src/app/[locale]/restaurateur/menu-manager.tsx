"use client";

import { useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import { Pencil, Plus, RefreshCw, Trash2 } from "lucide-react";
import {
  MenuCategoryPayloadSchema,
  MenuDishPayloadSchema,
  type MenuCategoryPayload,
  type RestaurantDish,
  type RestaurantMenuCategory,
  type RestaurantMenuResponse,
} from "@nudf/shared-types";
import { FreshnessMeter } from "@/components/freshness-badge";
import { Button } from "@/components/ui/button";
import { authErrorMessage, fieldErrors } from "@/lib/auth-client";
import { formatVerificationDate } from "@/lib/format";
import {
  createCategory,
  createDish,
  deleteCategory,
  deleteDish,
  reorderCategories,
  setDishAvailability,
  updateCategory,
  updateDish,
  verifyMenu,
} from "@/lib/menu-client";
import { MenuDishRow } from "./menu-dish-row";

interface MenuManagerProps {
  locale: string;
  menu: RestaurantMenuResponse;
}

interface CategoryDraft {
  id: number | null;
  name: string;
  description: string;
}

interface DishDraft {
  id: number | null;
  categoryId: number | null;
  name: string;
  description: string;
  priceFcfa: string;
  ingredients: string;
  allergens: string;
  preparationTime: string;
  isAvailable: boolean;
  isFeatured: boolean;
}

type Notice = { kind: "success" | "error"; text: string };

function splitTags(value: string): string[] {
  return value
    .split(",")
    .map((part) => part.trim())
    .filter((part) => part !== "");
}

function priceInFcfa(cents: number): string {
  return String(cents / 100);
}

function dishDraftFrom(
  dish: RestaurantDish,
  categories: RestaurantMenuCategory[],
): DishDraft {
  const known =
    dish.category_id !== null &&
    categories.some((entry) => entry.category?.id === dish.category_id);

  return {
    id: dish.id,
    categoryId: known ? dish.category_id : null,
    name: dish.name,
    description: dish.description ?? "",
    priceFcfa: priceInFcfa(dish.price),
    ingredients: dish.ingredients.join(", "),
    allergens: dish.allergens.join(", "),
    preparationTime:
      dish.preparation_time === null ? "" : String(dish.preparation_time),
    isAvailable: dish.is_available,
    isFeatured: dish.is_featured,
  };
}

function emptyDishDraft(categoryId: number | null): DishDraft {
  return {
    id: null,
    categoryId,
    name: "",
    description: "",
    priceFcfa: "",
    ingredients: "",
    allergens: "",
    preparationTime: "",
    isAvailable: true,
    isFeatured: false,
  };
}

/**
 * Place un plat dans la bonne section, puis trie les plats par nom.
 *
 * La réponse serveur fait foi : un plat déplacé de catégorie ne reste jamais
 * affiché dans l'ancienne section.
 */
function withDish(
  categories: RestaurantMenuCategory[],
  dish: RestaurantDish,
  locale: string,
): RestaurantMenuCategory[] {
  const withoutDish = categories.map((entry) => ({
    ...entry,
    dishes: entry.dishes.filter((item) => item.id !== dish.id),
  }));

  const targetIndex = withoutDish.findIndex(
    (entry) => entry.category?.id === dish.category_id,
  );
  let target = targetIndex >= 0 ? withoutDish[targetIndex] : undefined;

  if (target === undefined) {
    target = withoutDish.find((entry) => entry.category === null);

    if (target === undefined) {
      target = { category: null, dishes: [] };
      withoutDish.push(target);
    }
  }

  target.dishes = [...target.dishes, dish].sort((left, right) =>
    left.name.localeCompare(right.name, locale),
  );

  return withoutDish;
}

function withoutDish(
  categories: RestaurantMenuCategory[],
  dishId: number,
): RestaurantMenuCategory[] {
  return categories.map((entry) => ({
    ...entry,
    dishes: entry.dishes.filter((dish) => dish.id !== dishId),
  }));
}

const inputClass =
  "min-h-11 w-full border border-input bg-background px-3 text-base text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring";
const labelClass = "mb-1 block text-sm font-semibold text-foreground";
const hintClass = "mb-1 text-xs text-muted-foreground";

/**
 * Éditeur du menu complet du restaurateur connecté (ticket #62).
 *
 * Le brouillon reste local : une erreur serveur ne vide jamais la saisie.
 * Chaque écriture est confirmée par l'API avant de mettre l'état à jour, et
 * aucun succès n'est affiché avant la réponse.
 */
export function MenuManager({
  locale,
  menu,
}: MenuManagerProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const [categories, setCategories] = useState<RestaurantMenuCategory[]>(
    menu.categories,
  );
  const [menuUpdatedAt, setMenuUpdatedAt] = useState(menu.menu_updated_at);
  const [freshnessDays, setFreshnessDays] = useState(menu.freshness_days);
  const [categoryDraft, setCategoryDraft] = useState<CategoryDraft | null>(null);
  const [dishDraft, setDishDraft] = useState<DishDraft | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [pendingDishes, setPendingDishes] = useState<ReadonlySet<number>>(
    new Set(),
  );
  const [notice, setNotice] = useState<Notice | null>(null);
  const [validation, setValidation] = useState<Record<string, string[]>>({});

  const freshnessLabel =
    freshnessDays === null
      ? t("freshness_none")
      : t("freshness", { days: freshnessDays });

  const movableCategories = categories.filter(
    (entry): entry is RestaurantMenuCategory & { category: NonNullable<RestaurantMenuCategory["category"]> } =>
      entry.category !== null,
  );
  const uncategorized = categories.find((entry) => entry.category === null);

  function clearFeedback(): void {
    setNotice(null);
    setValidation({});
  }

  function startCategory(draft: CategoryDraft): void {
    clearFeedback();
    setCategoryDraft(draft);
    setDishDraft(null);
  }

  function startDish(categoryId: number | null, dish?: RestaurantDish): void {
    clearFeedback();
    const fallbackCategory =
      categoryId ?? movableCategories[0]?.category.id ?? null;

    setDishDraft(
      dish === undefined
        ? emptyDishDraft(fallbackCategory)
        : dishDraftFrom(dish, categories),
    );
    setCategoryDraft(null);
  }

  async function handleCategorySubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (categoryDraft === null || busy !== null) {
      return;
    }

    const parsed = MenuCategoryPayloadSchema.safeParse({
      name: categoryDraft.name,
      description:
        categoryDraft.description.trim() === ""
          ? null
          : categoryDraft.description,
    });

    clearFeedback();

    if (!parsed.success) {
      const next: Record<string, string[]> = {};

      for (const issue of parsed.error.issues) {
        const key = issue.path.join(".") || "name";
        (next[key] ??= []).push(t("menu_invalid_field"));
      }

      setValidation(next);
      setNotice({ kind: "error", text: t("menu_validation_error") });

      return;
    }

    setBusy("category");

    try {
      const payload: MenuCategoryPayload = parsed.data;

      if (categoryDraft.id === null) {
        const result = await createCategory(payload);
        setCategories((current) => [
          ...current,
          { category: result.category, dishes: [] },
        ]);
        setNotice({ kind: "success", text: t("menu_category_saved") });
      } else {
        const result = await updateCategory(categoryDraft.id, payload);
        setCategories((current) =>
          current.map((entry) =>
            entry.category?.id === result.category.id
              ? { ...entry, category: result.category }
              : entry,
          ),
        );
        setNotice({ kind: "success", text: t("menu_category_saved") });
      }

      setCategoryDraft(null);
    } catch (caught) {
      setValidation(fieldErrors(caught));
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("menu_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  async function handleDeleteCategory(entry: RestaurantMenuCategory): Promise<void> {
    const category = entry.category;

    if (category === null || busy !== null) {
      return;
    }

    if (!window.confirm(t("menu_delete_category_confirm", { name: category.name }))) {
      return;
    }

    clearFeedback();
    setBusy(`category-delete-${category.id}`);

    try {
      await deleteCategory(category.id);
      setCategories((current) =>
        current.filter((item) => item.category?.id !== category.id),
      );
      setNotice({ kind: "success", text: t("menu_category_deleted") });
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("menu_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  async function moveCategory(categoryId: number, direction: -1 | 1): Promise<void> {
    const from = movableCategories.findIndex(
      (entry) => entry.category.id === categoryId,
    );
    const to = from + direction;

    if (from < 0 || to < 0 || to >= movableCategories.length || busy !== null) {
      return;
    }

    const previous = categories;
    const reordered = [...movableCategories];
    const moved = reordered[from];

    if (moved === undefined) {
      return;
    }

    reordered.splice(from, 1);
    reordered.splice(to, 0, moved);
    const next = uncategorized === undefined
      ? reordered
      : [...reordered, uncategorized];

    clearFeedback();
    setCategories(next);
    setBusy("reorder");

    try {
      await reorderCategories({
        ids: reordered.map((entry) => entry.category.id),
      });
      setNotice({ kind: "success", text: t("menu_category_saved") });
    } catch (caught) {
      setCategories(previous);
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("menu_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  async function handleDishSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (dishDraft === null || busy !== null) {
      return;
    }

    const price = Number(dishDraft.priceFcfa.replace(",", "."));
    const preparationTime =
      dishDraft.preparationTime.trim() === ""
        ? null
        : Number(dishDraft.preparationTime);

    const parsed = MenuDishPayloadSchema.safeParse({
      category_id: dishDraft.categoryId ?? undefined,
      name: dishDraft.name,
      description:
        dishDraft.description.trim() === "" ? null : dishDraft.description,
      price: Number.isFinite(price) ? Math.round(price * 100) : Number.NaN,
      ingredients: splitTags(dishDraft.ingredients),
      allergens: splitTags(dishDraft.allergens).map((code) =>
        code.toLocaleLowerCase(locale),
      ),
      is_available: dishDraft.isAvailable,
      is_featured: dishDraft.isFeatured,
      preparation_time:
        preparationTime === null || Number.isFinite(preparationTime)
          ? preparationTime
          : Number.NaN,
    });

    clearFeedback();

    if (!parsed.success) {
      const next: Record<string, string[]> = {};

      for (const issue of parsed.error.issues) {
        const key = issue.path.join(".") || "name";
        (next[key] ??= []).push(t("menu_invalid_field"));
      }

      setValidation(next);
      setNotice({ kind: "error", text: t("menu_validation_error") });

      return;
    }

    setBusy("dish");

    try {
      const result =
        dishDraft.id === null
          ? await createDish(parsed.data)
          : await updateDish(dishDraft.id, parsed.data);

      setCategories((current) => withDish(current, result.dish, locale));
      setDishDraft(null);
      setNotice({ kind: "success", text: t("menu_dish_saved") });
    } catch (caught) {
      setValidation(fieldErrors(caught));
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("menu_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  async function handleDeleteDish(dish: RestaurantDish): Promise<void> {
    if (busy !== null) {
      return;
    }

    if (!window.confirm(t("menu_delete_dish_confirm", { name: dish.name }))) {
      return;
    }

    clearFeedback();
    setBusy(`dish-delete-${dish.id}`);

    try {
      await deleteDish(dish.id);
      setCategories((current) => withoutDish(current, dish.id));
      setNotice({ kind: "success", text: t("menu_dish_deleted") });
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("menu_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  function handlePhotoUpdated(dish: RestaurantDish): void {
    clearFeedback();
    setCategories((current) => withDish(current, dish, locale));
    setNotice({ kind: "success", text: t("dish_photo_saved") });
  }

  async function handleAvailability(dish: RestaurantDish): Promise<void> {
    if (pendingDishes.has(dish.id)) {
      return;
    }

    clearFeedback();
    setPendingDishes((current) => new Set(current).add(dish.id));

    try {
      const result = await setDishAvailability(dish.id, {
        is_available: !dish.is_available,
      });
      setCategories((current) => withDish(current, result.dish, locale));
      setNotice({ kind: "success", text: t("menu_dish_saved") });
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("toggle_error")),
      });
    } finally {
      setPendingDishes((current) => {
        const next = new Set(current);
        next.delete(dish.id);
        return next;
      });
    }
  }

  async function handleVerify(): Promise<void> {
    if (busy !== null) {
      return;
    }

    clearFeedback();
    setBusy("verify");

    try {
      const result = await verifyMenu();
      setMenuUpdatedAt(result.menu_updated_at);
      setFreshnessDays(result.freshness_days);
      setNotice({ kind: "success", text: t("confirm_success") });
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("confirm_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  return (
    <section aria-labelledby="menu-manager-title">
      <h2
        id="menu-manager-title"
        className="font-display text-2xl font-bold text-foreground"
      >
        {t("menu_manage_title")}
      </h2>
      <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
        {t("menu_manage_intro")}
      </p>

      <div className="mt-4 flex flex-col gap-4 border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0">
          <FreshnessMeter days={freshnessDays} label={freshnessLabel} />
          <p
            data-testid="menu-freshness"
            className="mt-2 text-sm font-bold text-foreground"
          >
            {freshnessLabel}
          </p>
          <p className="mt-1 text-xs text-muted-foreground">
            {menuUpdatedAt === null
              ? t("never_verified")
              : t("last_verified", {
                  date: formatVerificationDate(menuUpdatedAt),
                })}
          </p>
        </div>

        <div className="flex flex-col gap-2 sm:items-end">
          <Button
            type="button"
            onClick={handleVerify}
            disabled={busy === "verify"}
            className="min-h-11"
          >
            <RefreshCw size={16} aria-hidden="true" />
            {busy === "verify" ? t("confirming") : t("confirm")}
          </Button>
          <Link
            href={`/${locale}/restaurants/${menu.restaurant.slug}`}
            className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
          >
            {t("public_link")}
          </Link>
        </div>
      </div>

      {notice === null ? null : (
        <p
          role={notice.kind === "error" ? "alert" : "status"}
          data-testid={notice.kind === "error" ? "menu-error" : "menu-notice"}
          className={[
            "mt-4 border p-3 text-sm leading-relaxed",
            notice.kind === "error"
              ? "border-destructive/40 bg-destructive/10 text-destructive"
              : "border-primary/40 bg-primary/5 text-foreground",
          ].join(" ")}
        >
          {notice.text}
        </p>
      )}

      <div className="mt-6 flex flex-col gap-3">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h3 className="font-display text-xl font-bold text-foreground">
            {t("menu_categories_title")}
          </h3>
          <Button
            type="button"
            variant="outline"
            onClick={() => startCategory({ id: null, name: "", description: "" })}
            disabled={busy !== null}
          >
            <Plus size={16} aria-hidden="true" />
            {t("menu_add_category")}
          </Button>
        </div>

        {categoryDraft !== null && categoryDraft.id === null ? (
          <form
            onSubmit={handleCategorySubmit}
            className="border border-border bg-background p-3"
            noValidate
          >
            <h4 className="font-display text-lg font-bold text-foreground">
              {t("menu_new_category")}
            </h4>
            <CategoryFields
              draft={categoryDraft}
              onChange={setCategoryDraft}
              validation={validation}
              pending={busy === "category"}
              onCancel={() => setCategoryDraft(null)}
            />
          </form>
        ) : null}

        {movableCategories.length === 0 ? (
          <p className="border border-border bg-card p-4 text-sm text-muted-foreground">
            {t("menu_empty_categories")}
          </p>
        ) : null}

        {movableCategories.map((entry, index) => {
          const category = entry.category;
          const categoryId = `menu-category-${category.id}`;

          return (
            <section
              key={category.id}
              aria-labelledby={categoryId}
              className="border border-border bg-card p-3"
            >
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <h4
                    id={categoryId}
                    className="break-words font-display text-lg font-bold text-foreground"
                  >
                    {category.name}
                  </h4>
                  {category.description === null ? null : (
                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                      {category.description}
                    </p>
                  )}
                </div>

                <div className="flex flex-wrap gap-1">
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-label={`${t("menu_move_up")} ${category.name}`}
                    disabled={index === 0 || busy !== null}
                    onClick={() => moveCategory(category.id, -1)}
                  >
                    {t("menu_move_up")}
                  </Button>
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-label={`${t("menu_move_down")} ${category.name}`}
                    disabled={
                      index === movableCategories.length - 1 || busy !== null
                    }
                    onClick={() => moveCategory(category.id, 1)}
                  >
                    {t("menu_move_down")}
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`${t("menu_edit_category")} ${category.name}`}
                    disabled={busy !== null}
                    onClick={() =>
                      startCategory({
                        id: category.id,
                        name: category.name,
                        description: category.description ?? "",
                      })
                    }
                  >
                    <Pencil size={16} aria-hidden="true" />
                    {t("menu_edit_category")}
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`${t("menu_delete_category")} ${category.name}`}
                    disabled={busy !== null}
                    onClick={() => handleDeleteCategory(entry)}
                  >
                    <Trash2 size={16} aria-hidden="true" />
                    {t("menu_delete_category")}
                  </Button>
                </div>
              </div>

              {categoryDraft !== null && categoryDraft.id === category.id ? (
                <form
                  onSubmit={handleCategorySubmit}
                  className="mt-3 border-t border-border pt-3"
                  noValidate
                >
                  <CategoryFields
                    draft={categoryDraft}
                    onChange={setCategoryDraft}
                    validation={validation}
                    pending={busy === "category"}
                    onCancel={() => setCategoryDraft(null)}
                  />
                </form>
              ) : null}

              <ul className="mt-3 flex flex-col border-t border-border">
                {entry.dishes.map((dish) => (
                  <MenuDishRow
                    key={dish.id}
                    dish={dish}
                    pending={pendingDishes.has(dish.id)}
                    actionsDisabled={busy !== null}
                    onToggle={handleAvailability}
                    onEdit={(item) => startDish(item.category_id, item)}
                    onDelete={handleDeleteDish}
                    onPhotoUpdated={handlePhotoUpdated}
                  />
                ))}
              </ul>

              <div className="mt-2">
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => startDish(category.id)}
                  disabled={busy !== null}
                >
                  <Plus size={16} aria-hidden="true" />
                  {t("menu_add_dish")}
                </Button>
              </div>
            </section>
          );
        })}

        {uncategorized !== undefined && uncategorized.dishes.length > 0 ? (
          <section
            aria-labelledby="menu-category-uncategorized"
            className="border border-border bg-card p-3"
          >
            <h4
              id="menu-category-uncategorized"
              className="font-display text-lg font-bold text-foreground"
            >
              {t("uncategorized")}
            </h4>
            <ul className="mt-3 flex flex-col border-t border-border">
              {uncategorized.dishes.map((dish) => (
                <MenuDishRow
                  key={dish.id}
                  dish={dish}
                  pending={pendingDishes.has(dish.id)}
                  actionsDisabled={busy !== null}
                  onToggle={handleAvailability}
                  onEdit={(item) => startDish(null, item)}
                  onDelete={handleDeleteDish}
                  onPhotoUpdated={handlePhotoUpdated}
                />
              ))}
            </ul>
          </section>
        ) : null}

        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
          <h3 className="font-display text-xl font-bold text-foreground">
            {t("menu_dishes_title")}
          </h3>
          <Button
            type="button"
            variant="outline"
            onClick={() => startDish(null)}
            disabled={busy !== null || movableCategories.length === 0}
          >
            <Plus size={16} aria-hidden="true" />
            {t("menu_add_dish")}
          </Button>
        </div>

        {dishDraft === null ? null : (
          <form
            onSubmit={handleDishSubmit}
            className="border border-border bg-background p-3"
            noValidate
          >
            <h4 className="font-display text-lg font-bold text-foreground">
              {dishDraft.id === null ? t("menu_new_dish") : t("menu_edit_dish_title")}
            </h4>
            <DishFields
              draft={dishDraft}
              categories={movableCategories}
              validation={validation}
              pending={busy === "dish"}
              onChange={setDishDraft}
              onCancel={() => setDishDraft(null)}
            />
          </form>
        )}
      </div>
    </section>
  );
}

interface CategoryFieldsProps {
  draft: CategoryDraft;
  validation: Record<string, string[]>;
  pending: boolean;
  onChange: (draft: CategoryDraft) => void;
  onCancel: () => void;
}

function CategoryFields({
  draft,
  validation,
  pending,
  onChange,
  onCancel,
}: CategoryFieldsProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const nameErrors = validation.name ?? [];
  const descriptionErrors = validation.description ?? [];

  return (
    <div className="mt-2 flex flex-col gap-3">
      <div>
        <label htmlFor="menu-category-name" className={labelClass}>
          {t("menu_category_name")}
        </label>
        <input
          id="menu-category-name"
          name="name"
          type="text"
          required
          minLength={2}
          maxLength={120}
          value={draft.name}
          onChange={(event) => onChange({ ...draft, name: event.target.value })}
          aria-invalid={nameErrors.length === 0 ? undefined : true}
          aria-describedby={nameErrors.length === 0 ? undefined : "menu-category-name-error"}
          className={inputClass}
        />
        {nameErrors.length === 0 ? null : (
          <p
            id="menu-category-name-error"
            role="alert"
            className="mt-1 text-sm text-destructive"
          >
            {nameErrors.join(" ")}
          </p>
        )}
      </div>

      <div>
        <label htmlFor="menu-category-description" className={labelClass}>
          {t("menu_category_description")}
        </label>
        <textarea
          id="menu-category-description"
          name="description"
          rows={2}
          maxLength={2000}
          value={draft.description}
          onChange={(event) =>
            onChange({ ...draft, description: event.target.value })
          }
          aria-invalid={descriptionErrors.length === 0 ? undefined : true}
          aria-describedby={
            descriptionErrors.length === 0
              ? undefined
              : "menu-category-description-error"
          }
          className={`${inputClass} min-h-20 py-2`}
        />
        {descriptionErrors.length === 0 ? null : (
          <p
            id="menu-category-description-error"
            role="alert"
            className="mt-1 text-sm text-destructive"
          >
            {descriptionErrors.join(" ")}
          </p>
        )}
      </div>

      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={pending}>
          {pending ? t("menu_saving") : t("menu_save_category")}
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel} disabled={pending}>
          {t("menu_cancel")}
        </Button>
      </div>
    </div>
  );
}

interface DishFieldsProps {
  draft: DishDraft;
  categories: Array<
    RestaurantMenuCategory & {
      category: NonNullable<RestaurantMenuCategory["category"]>;
    }
  >;
  validation: Record<string, string[]>;
  pending: boolean;
  onChange: (draft: DishDraft) => void;
  onCancel: () => void;
}

function DishFields({
  draft,
  categories,
  validation,
  pending,
  onChange,
  onCancel,
}: DishFieldsProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");

  function errorFor(field: string): string[] {
    return validation[field] ?? [];
  }

  const categoryErrors = errorFor("category_id");

  return (
    <div className="mt-2 flex flex-col gap-3">
      <div>
        <label htmlFor="menu-dish-category" className={labelClass}>
          {t("menu_dish_category")}
        </label>
        <select
          id="menu-dish-category"
          name="category_id"
          value={draft.categoryId === null ? "" : String(draft.categoryId)}
          onChange={(event) =>
            onChange({
              ...draft,
              categoryId:
                event.target.value === "" ? null : Number(event.target.value),
            })
          }
          aria-invalid={categoryErrors.length === 0 ? undefined : true}
          aria-describedby={
            categoryErrors.length === 0 ? undefined : "menu-dish-category-error"
          }
          className={inputClass}
        >
          <option value="">{t("menu_no_category")}</option>
          {categories.map((entry) => (
            <option key={entry.category.id} value={String(entry.category.id)}>
              {entry.category.name}
            </option>
          ))}
        </select>
        {categoryErrors.length === 0 ? null : (
          <p
            id="menu-dish-category-error"
            role="alert"
            className="mt-1 text-sm text-destructive"
          >
            {categoryErrors.join(" ")}
          </p>
        )}
      </div>

      <div>
        <label htmlFor="menu-dish-name" className={labelClass}>
          {t("menu_dish_name")}
        </label>
        <input
          id="menu-dish-name"
          name="name"
          type="text"
          required
          minLength={2}
          maxLength={180}
          value={draft.name}
          onChange={(event) => onChange({ ...draft, name: event.target.value })}
          aria-invalid={errorFor("name").length === 0 ? undefined : true}
          className={inputClass}
        />
      </div>

      <div>
        <label htmlFor="menu-dish-description" className={labelClass}>
          {t("menu_dish_description")}
        </label>
        <textarea
          id="menu-dish-description"
          name="description"
          rows={3}
          maxLength={2000}
          value={draft.description}
          onChange={(event) =>
            onChange({ ...draft, description: event.target.value })
          }
          className={`${inputClass} min-h-24 py-2`}
        />
      </div>

      <div className="grid gap-3 sm:grid-cols-2">
        <div>
          <label htmlFor="menu-dish-price" className={labelClass}>
            {t("menu_dish_price")}
          </label>
          <input
            id="menu-dish-price"
            name="price"
            type="number"
            required
            min={0}
            step={1}
            inputMode="numeric"
            value={draft.priceFcfa}
            onChange={(event) =>
              onChange({ ...draft, priceFcfa: event.target.value })
            }
            aria-invalid={errorFor("price").length === 0 ? undefined : true}
            aria-describedby="menu-dish-price-hint"
            className={inputClass}
          />
          <p id="menu-dish-price-hint" className={hintClass}>
            {t("menu_dish_price_hint")}
          </p>
        </div>

        <div>
          <label htmlFor="menu-dish-prep-time" className={labelClass}>
            {t("menu_dish_prep_time")}
          </label>
          <input
            id="menu-dish-prep-time"
            name="preparation_time"
            type="number"
            min={1}
            max={240}
            inputMode="numeric"
            value={draft.preparationTime}
            onChange={(event) =>
              onChange({ ...draft, preparationTime: event.target.value })
            }
            className={inputClass}
          />
        </div>
      </div>

      <div className="grid gap-3 sm:grid-cols-2">
        <div>
          <label htmlFor="menu-dish-ingredients" className={labelClass}>
            {t("menu_dish_ingredients")}
          </label>
          <input
            id="menu-dish-ingredients"
            name="ingredients"
            type="text"
            value={draft.ingredients}
            onChange={(event) =>
              onChange({ ...draft, ingredients: event.target.value })
            }
            aria-describedby="menu-dish-ingredients-hint"
            className={inputClass}
          />
          <p id="menu-dish-ingredients-hint" className={hintClass}>
            {t("menu_dish_tags_hint")}
          </p>
        </div>

        <div>
          <label htmlFor="menu-dish-allergens" className={labelClass}>
            {t("menu_dish_allergens")}
          </label>
          <input
            id="menu-dish-allergens"
            name="allergens"
            type="text"
            value={draft.allergens}
            onChange={(event) =>
              onChange({ ...draft, allergens: event.target.value })
            }
            aria-describedby="menu-dish-allergens-hint"
            className={inputClass}
          />
          <p id="menu-dish-allergens-hint" className={hintClass}>
            {t("menu_dish_allergens_hint")}
          </p>
        </div>
      </div>

      <div className="flex flex-wrap gap-4">
        <label className="inline-flex min-h-11 items-center gap-2 text-sm text-foreground">
          <input
            type="checkbox"
            checked={draft.isAvailable}
            onChange={(event) =>
              onChange({ ...draft, isAvailable: event.target.checked })
            }
            className="h-5 w-5 border border-input"
          />
          {t("menu_dish_available")}
        </label>

        <label className="inline-flex min-h-11 items-center gap-2 text-sm text-foreground">
          <input
            type="checkbox"
            checked={draft.isFeatured}
            onChange={(event) =>
              onChange({ ...draft, isFeatured: event.target.checked })
            }
            className="h-5 w-5 border border-input"
          />
          {t("menu_dish_featured")}
        </label>
      </div>

      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={pending}>
          {pending ? t("menu_saving") : t("menu_save_dish")}
        </Button>
        <Button type="button" variant="ghost" onClick={onCancel} disabled={pending}>
          {t("menu_cancel")}
        </Button>
      </div>
    </div>
  );
}
