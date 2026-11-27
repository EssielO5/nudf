"use client";

import Image from "next/image";
import { useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { ImagePlus, Trash2 } from "lucide-react";
import type { RestaurantProfile } from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { authErrorMessage } from "@/lib/auth-client";
import {
  deleteRestaurantPhoto,
  uploadRestaurantPhoto,
  type RestaurantPhotoKind,
} from "@/lib/profile-client";

interface RestaurantPhotosProps {
  restaurant: RestaurantProfile;
}

type Notice = { kind: "success" | "error"; text: string };

/**
 * Couverture et logo du restaurant (ticket #63).
 *
 * Chaque photo est remplacée immédiatement après le choix du fichier. L'aperçu
 * vient de l'URL signée renvoyée par l'API : aucune image locale n'est
 * conservée, et une erreur serveur laisse la photo précédente en place.
 */
export function RestaurantPhotos({
  restaurant,
}: RestaurantPhotosProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const router = useRouter();
  const [photos, setPhotos] = useState({
    cover_image: restaurant.cover_image,
    logo: restaurant.logo,
  });
  const [busy, setBusy] = useState<RestaurantPhotoKind | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);

  function fileHandler(kind: RestaurantPhotoKind) {
    return async (event: React.ChangeEvent<HTMLInputElement>): Promise<void> => {
      const file = event.target.files?.[0];
      event.target.value = "";

      if (file === undefined || busy !== null) {
        return;
      }

      setBusy(kind);
      setNotice(null);

      try {
        const updated = await uploadRestaurantPhoto(kind, file);
        setPhotos({
          cover_image: updated.cover_image,
          logo: updated.logo,
        });
        setNotice({ kind: "success", text: t("photo_saved") });
        router.refresh();
      } catch (caught) {
        setNotice({
          kind: "error",
          text: authErrorMessage(caught, t("photo_error")),
        });
      } finally {
        setBusy(null);
      }
    };
  }

  async function remove(kind: RestaurantPhotoKind): Promise<void> {
    if (busy !== null || !window.confirm(t("photo_delete_confirm"))) {
      return;
    }

    setBusy(kind);
    setNotice(null);

    try {
      const updated = await deleteRestaurantPhoto(kind);
      setPhotos({
        cover_image: updated.cover_image,
        logo: updated.logo,
      });
      setNotice({ kind: "success", text: t("photo_deleted") });
      router.refresh();
    } catch (caught) {
      setNotice({
        kind: "error",
        text: authErrorMessage(caught, t("photo_error")),
      });
    } finally {
      setBusy(null);
    }
  }

  return (
    <section aria-labelledby="restaurant-photos-title">
      <h2
        id="restaurant-photos-title"
        className="font-display text-2xl font-bold text-foreground"
      >
        {t("photos_title")}
      </h2>
      <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
        {t("photos_intro")}
      </p>
      <p className="mt-1 text-xs text-muted-foreground">
        {t("photo_formats")}
      </p>

      {notice === null ? null : (
        <p
          role={notice.kind === "error" ? "alert" : "status"}
          data-testid={notice.kind === "error" ? "photo-error" : "photo-notice"}
          className={[
            "mt-3 border p-3 text-sm leading-relaxed",
            notice.kind === "error"
              ? "border-destructive/40 bg-destructive/10 text-destructive"
              : "border-primary/40 bg-primary/5 text-foreground",
          ].join(" ")}
        >
          {notice.text}
        </p>
      )}

      <div className="mt-4 grid gap-4 md:grid-cols-[minmax(0,1fr)_220px]">
        <div className="border border-border bg-card p-3">
          <h3 className="text-sm font-bold text-foreground">
            {t("photo_cover")}
          </h3>
          <div className="relative mt-2 aspect-[16/9] w-full overflow-hidden border border-border bg-muted">
            {photos.cover_image === null ? (
              <p className="flex h-full items-center justify-center px-4 text-center text-sm text-muted-foreground">
                {t("photo_none")}
              </p>
            ) : (
              <Image
                src={photos.cover_image}
                alt=""
                fill
                sizes="(max-width: 768px) 100vw, 560px"
                className="object-cover"
                id="restaurant-cover-preview"
              />
            )}
          </div>
          <div className="mt-3 flex flex-wrap gap-2">
            <PhotoInput
              id="photo-cover"
              label={
                busy === "cover"
                  ? t("photo_uploading")
                  : photos.cover_image === null
                    ? t("photo_choose")
                    : t("photo_replace")
              }
              disabled={busy !== null}
              onChange={fileHandler("cover")}
            />
            {photos.cover_image === null ? null : (
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="min-h-11"
                data-testid="photo-delete-cover"
                disabled={busy !== null}
                onClick={() => void remove("cover")}
              >
                <Trash2 size={16} aria-hidden="true" />
                {t("photo_delete")}
              </Button>
            )}
          </div>
        </div>

        <div className="border border-border bg-card p-3">
          <h3 className="text-sm font-bold text-foreground">
            {t("photo_logo")}
          </h3>
          <div className="relative mt-2 h-24 w-24 overflow-hidden border border-border bg-muted">
            {photos.logo === null ? (
              <p className="flex h-full items-center justify-center p-2 text-center text-xs text-muted-foreground">
                {t("photo_none")}
              </p>
            ) : (
              <Image
                src={photos.logo}
                alt=""
                fill
                sizes="96px"
                className="object-contain"
                id="restaurant-logo-preview"
              />
            )}
          </div>
          <div className="mt-3 flex flex-wrap gap-2">
            <PhotoInput
              id="photo-logo"
              label={
                busy === "logo"
                  ? t("photo_uploading")
                  : photos.logo === null
                    ? t("photo_choose")
                    : t("photo_replace")
              }
              disabled={busy !== null}
              onChange={fileHandler("logo")}
            />
            {photos.logo === null ? null : (
              <Button
                type="button"
                variant="outline"
                size="sm"
                className="min-h-11"
                data-testid="photo-delete-logo"
                disabled={busy !== null}
                onClick={() => void remove("logo")}
              >
                <Trash2 size={16} aria-hidden="true" />
                {t("photo_delete")}
              </Button>
            )}
          </div>
        </div>
      </div>
    </section>
  );
}

interface PhotoInputProps {
  id: string;
  label: string;
  disabled: boolean;
  onChange: (event: React.ChangeEvent<HTMLInputElement>) => void;
}

/**
 * Champ fichier inaccessible au clavier via son label stylé, avec l'input
 * natif conservé pour Playwright et les lecteurs d'écran.
 */
function PhotoInput({
  id,
  label,
  disabled,
  onChange,
}: PhotoInputProps): React.JSX.Element {
  const input = useRef<HTMLInputElement>(null);

  return (
    <>
      <input
        ref={input}
        id={id}
        type="file"
        accept="image/jpeg,image/png,image/webp,image/avif"
        aria-label={label}
        className="sr-only"
        disabled={disabled}
        onChange={onChange}
      />
      <Button
        type="button"
        variant="outline"
        size="sm"
        className="min-h-11"
        disabled={disabled}
        onClick={() => input.current?.click()}
      >
        <ImagePlus size={16} aria-hidden="true" />
        {label}
      </Button>
    </>
  );
}
