export default function Loading() {
  return (
    <div className="container-page py-12" aria-busy="true" aria-label="Loading">
      <div className="mx-auto max-w-4xl animate-pulse space-y-6">
        <div className="h-4 w-32 rounded bg-neutral-200" />
        <div className="card grid gap-8 p-6 sm:grid-cols-[auto_1fr_auto] sm:items-center">
          <div className="h-20 w-20 rounded-2xl bg-neutral-200" />
          <div className="space-y-3">
            <div className="h-7 w-48 rounded bg-neutral-200" />
            <div className="h-4 w-32 rounded bg-neutral-200" />
          </div>
          <div className="h-11 w-44 rounded-xl bg-neutral-200" />
        </div>
        <div className="grid gap-6 lg:grid-cols-[1fr_1.35fr]">
          <div className="card h-52 p-6" />
          <div className="card h-64 p-6" />
        </div>
      </div>
    </div>
  );
}
