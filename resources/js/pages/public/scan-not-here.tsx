import { Head, Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { dashboard } from "@/generated/routes/vendor";

/** A scanned label that belongs to another shop, or to a ticket this person may not open. */
export default function ScanNotHere() {
  return (
    <main className="mx-auto flex min-h-svh w-full max-w-lg flex-col justify-center gap-4 p-4">
      <Head title="Not available" />
      <Card>
        <CardContent className="flex flex-col gap-3 p-6">
          <h1 className="text-xl font-semibold">
            This label is not for this account
          </h1>
          <p className="text-muted-foreground">
            The ticket belongs to another shop, its label was reprinted, or you
            do not have access to it.
          </p>
          <div>
            <Button render={<Link href={dashboard.url()} />}>
              Go to the dashboard
            </Button>
          </div>
        </CardContent>
      </Card>
    </main>
  );
}
