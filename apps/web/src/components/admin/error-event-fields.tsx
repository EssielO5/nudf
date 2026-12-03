import type { AdminErrorEvent } from "@nudf/shared-types";

export interface ErrorEventFieldLabels {
  message: string;
  url: string;
  request: string;
  trace: string;
  masked: string;
  none: string;
}

interface ErrorEventFieldsProps {
  event: AdminErrorEvent;
  labels: ErrorEventFieldLabels;
}

/**
 * Champs textuels d'une erreur du journal (ticket #58).
 *
 * `message`, `url`, `request` et `trace` viennent d'une requête qu'un
 * attaquant peut piloter : ils sont rendus comme des enfants texte, que React
 * échappe. Aucun `dangerouslySetInnerHTML`, aucun lien cliquable construit à
 * partir d'une URL stockée. Le contexte et la trace restent masqués tant que
 * la révélation journalisée n'a pas eu lieu.
 */
export function ErrorEventFields({
  event,
  labels,
}: ErrorEventFieldsProps): React.JSX.Element {
  return (
    <dl className="flex flex-col gap-4 text-sm">
      <div>
        <dt className="font-bold text-foreground">{labels.message}</dt>
        <dd
          data-testid="error-message"
          className="mt-1 whitespace-pre-wrap break-words font-mono text-xs"
        >
          {event.message}
        </dd>
      </div>
      <div>
        <dt className="font-bold text-foreground">{labels.url}</dt>
        <dd
          data-testid="error-url"
          className="mt-1 break-all font-mono text-xs"
        >
          {event.url ?? labels.none}
        </dd>
      </div>
      <div>
        <dt className="font-bold text-foreground">{labels.request}</dt>
        <dd className="mt-1">
          {event.revealed && event.request !== null ? (
            <pre
              data-testid="error-request"
              className="max-h-96 overflow-auto whitespace-pre-wrap break-words border border-border bg-muted/40 p-3 font-mono text-xs"
            >
              {JSON.stringify(event.request, null, 2)}
            </pre>
          ) : (
            <span className="text-muted-foreground">
              {event.has_request ? labels.masked : labels.none}
            </span>
          )}
        </dd>
      </div>
      <div>
        <dt className="font-bold text-foreground">{labels.trace}</dt>
        <dd className="mt-1">
          {event.revealed && event.trace !== null ? (
            <pre
              data-testid="error-trace"
              className="max-h-96 overflow-auto whitespace-pre-wrap break-words border border-border bg-muted/40 p-3 font-mono text-xs"
            >
              {event.trace}
            </pre>
          ) : (
            <span className="text-muted-foreground">
              {event.has_trace ? labels.masked : labels.none}
            </span>
          )}
        </dd>
      </div>
    </dl>
  );
}
