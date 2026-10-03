export default function Loading(): React.JSX.Element {
  return (
    <div
      className="container flex flex-col gap-4 py-8"
      aria-busy="true"
      aria-live="polite"
    >
      {[0, 1, 2].map((index) => (
        <div
          key={index}
          className="h-32 animate-pulse rounded-lg bg-muted"
        />
      ))}
    </div>
  );
}
