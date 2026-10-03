import { SearchX } from "lucide-react";

interface EmptyStateProps {
  title: string;
  hint: string;
}

export function EmptyState({ title, hint }: EmptyStateProps): React.JSX.Element {
  return (
    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed p-12 text-center">
      <SearchX size={32} aria-hidden className="text-muted-foreground" />
      <p className="text-lg font-semibold">{title}</p>
      <p className="max-w-prose text-sm text-muted-foreground">{hint}</p>
    </div>
  );
}
