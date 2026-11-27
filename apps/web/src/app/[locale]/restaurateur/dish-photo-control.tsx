"use client";

import Image from "next/image";
import { useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { ImagePlus, Trash2 } from "lucide-react";
import type { RestaurantDish } from "@nudf/shared-types";
import { authErrorMessage } from "@/lib/auth-client";
import { deleteDishPhoto, uploadDishPhoto } from "@/lib/menu-client";

interface DishPhotoControlProps {
  dish: RestaurantDish;
  disabled: boolean;
  onUpdated: (dish: RestaurantDish) => void;
}

/**
 * Photo d'un plat dans l'éditeur de menu (ticket #63).
 *
 * Le téléversement est immédiat et la réponse serveur remplace le plat dans
 * l'état du menu. Une erreur laisse la photo et le brouillon précédents.
 */
export function DishPhotoControl({
  dish,
  disabled,
  onUpdated,
}: DishPhotoControlProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const router = useRouter();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleChange(
    event: React.ChangeEvent<HTMLInputElement>,
  ): Promise<void> {
    const file = event.target.files?.[0];
    event.target.value = "";

    if (file === undefined || busy || disabled) {
      return;
    }

    setBusy(true);
    setError(null);

    try {
      const updated = await uploadDishPhoto(dish.id, file);
      onUpdated(updated);
      router.refresh();
    } catch (caught) {
      setError(authErrorMessage(caught, t("dish_photo_error")));
    } finally {
      setBusy(false);
    }
  }

  async function remove(): Promise<void> {
    if (busy || disabled || !window.confirm(t("dish_photo_delete_confirm", { name: dish.name }))) {
      return;
    }

    setBusy(true);
    setError(null);

    try {
      const updated = await deleteDishPhoto(dish.id);
      onUpdated(updated);
      router.refresh();
    } catch (caught) {
      setError(authErrorMessage(caught, t("dish_photo_error")));
    } finally {
      setBusy(false);
    }
  }

  const inputId = `dish-photo-${dish.id}`;

  return (
    <div className="flex w-[5.5rem] shrink-0 flex-col items-center gap-1">
      <div className="relative h-16 w-16 overflow-hidden border border-border bg-muted">
        {dish.image === null ? (
          <span
            aria-hidden="true"
            className="flex h-full items-center justify-center text-muted-foreground"
          >
            <ImagePlus size={20} />
          </span>
        ) : (
          <Image
            src={dish.image}
            alt=""
            fill
            sizes="64px"
            className="object-cover"
            id={`dish-photo-preview-${dish.id}`}
          />
        )}
      </div>

      <input
        ref={input}
        id={inputId}
        type="file"
        accept="image/jpeg,image/png,image/webp,image/avif"
        aria-label={`${dish.image === null ? t("dish_photo_add") : t("dish_photo_replace")} ${dish.name}`}
        className="sr-only"
        disabled={disabled || busy}
        onChange={handleChange}
      />
      <button
        type="button"
        disabled={disabled || busy}
        onClick={() => input.current?.click()}
        className="min-h-11 px-1 text-xs font-semibold text-primary underline-offset-2 hover:underline disabled:opacity-50"
      >
        {busy
          ? t("photo_uploading")
          : dish.image === null
            ? t("dish_photo_add")
            : t("dish_photo_replace")}
      </button>

      {dish.image === null ? null : (
        <button
          type="button"
          data-testid={`dish-photo-delete-${dish.id}`}
          disabled={disabled || busy}
          onClick={() => void remove()}
          className="inline-flex min-h-11 items-center gap-1 px-1 text-xs font-semibold text-destructive underline-offset-2 hover:underline disabled:opacity-50"
        >
          <Trash2 size={12} aria-hidden="true" />
          {t("photo_delete")}
        </button>
      )}

      {error === null ? null : (
        <p role="alert" className="text-center text-xs text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}
