import type { InputHTMLAttributes } from "react";

interface AuthFieldProps extends InputHTMLAttributes<HTMLInputElement> {
  id: string;
  label: string;
  hint?: string;
  errors?: string[];
}

/**
 * Champ de formulaire accessible (ticket #59).
 *
 * Label toujours visible, erreurs reliées par `aria-describedby`, cible
 * tactile de 44 px minimum et focus visible hérité de `globals.css`.
 */
export function AuthField({
  id,
  label,
  hint,
  errors,
  className,
  ...props
}: AuthFieldProps): React.JSX.Element {
  const errorId = `${id}-error`;
  const hintId = `${id}-hint`;
  const describedBy =
    [
      hint === undefined ? null : hintId,
      errors === undefined || errors.length === 0 ? null : errorId,
    ]
      .filter((value): value is string => value !== null)
      .join(" ") || undefined;

  return (
    <div>
      <label
        htmlFor={id}
        className="mb-1 block text-sm font-semibold text-foreground"
      >
        {label}
      </label>
      {hint === undefined ? null : (
        <p id={hintId} className="mb-1 text-xs text-muted-foreground">
          {hint}
        </p>
      )}
      <input
        id={id}
        aria-invalid={errors !== undefined && errors.length > 0 ? true : undefined}
        aria-describedby={describedBy}
        className={[
          "min-h-11 w-full border border-input bg-background px-3 text-base text-foreground",
          "placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring",
          errors !== undefined && errors.length > 0 ? "border-destructive" : "",
          className ?? "",
        ]
          .filter((value) => value !== "")
          .join(" ")}
        {...props}
      />
      {errors === undefined || errors.length === 0 ? null : (
        <p id={errorId} role="alert" className="mt-1 text-sm text-destructive">
          {errors.join(" ")}
        </p>
      )}
    </div>
  );
}
