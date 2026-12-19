import { Head, Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { home } from "@/generated/routes";

type ErrorStatus = 403 | 404 | 500 | 503;

const ERROR_CONTENT: Record<
  ErrorStatus,
  { title: string; description: string }
> = {
  403: {
    description: "You don't have permission to access this page.",
    title: "Forbidden",
  },
  404: {
    description: "Sorry, the page you are looking for could not be found.",
    title: "Page not found",
  },
  500: {
    description: "Whoops, something went wrong on our servers.",
    title: "Server error",
  },
  503: {
    description: "We're down for maintenance. Please check back soon.",
    title: "Service unavailable",
  },
};

const FALLBACK = {
  description: "An unexpected error occurred. Please try again.",
  title: "Something went wrong",
};

export default function ErrorPage({ status }: { status: number }) {
  const content = ERROR_CONTENT[status as ErrorStatus] ?? FALLBACK;

  return (
    <>
      <Head title={`${status} — ${content.title}`} />

      <main className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 px-6 text-center">
        <p className="text-primary font-mono text-7xl font-semibold tabular-nums">
          {status}
        </p>

        <div className="space-y-2">
          <h1 className="text-foreground text-2xl font-semibold">
            {content.title}
          </h1>
          <p className="text-muted-foreground max-w-md">
            {content.description}
          </p>
        </div>

        <Button render={<Link href={home().url} prefetch />}>
          Back to home
        </Button>
      </main>
    </>
  );
}
