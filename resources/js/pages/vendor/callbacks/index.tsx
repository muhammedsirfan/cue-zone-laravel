import { Link, router } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { done } from "@/generated/routes/vendor/callbacks";
import { show as showTicket } from "@/generated/routes/vendor/tickets";
import { formatDateTime } from "@/lib/datetime";

type Callback = {
  uuid: string;
  note: string | null;
  source: string;
  at: string;
  handled_at: string | null;
  handled_by: string | null;
  can_handle: boolean;
  ticket: {
    uuid: string;
    number: string;
    status_label: string;
    device: string;
    customer: string;
    phone: string;
  };
};

type Props = { open: Callback[]; recent: Callback[] };

function CallbackCard({ callback }: { callback: Callback }) {
  return (
    <Card>
      <CardContent className="flex flex-col gap-2 text-sm md:flex-row md:items-center md:justify-between">
        <div className="flex flex-col gap-1">
          <p className="font-medium">
            {callback.ticket.customer} ·{" "}
            <a
              className="underline"
              dir="ltr"
              href={`tel:${callback.ticket.phone}`}
            >
              {callback.ticket.phone}
            </a>
          </p>
          <p className="text-muted-foreground">
            <Link
              className="underline"
              href={showTicket.url(callback.ticket.uuid)}
            >
              {callback.ticket.number}
            </Link>{" "}
            · {callback.ticket.device} · {callback.ticket.status_label}
          </p>
          {callback.note && (
            <p className="whitespace-pre-line">{callback.note}</p>
          )}
          <p className="text-muted-foreground text-xs">
            Asked {formatDateTime(callback.at)}
            {callback.handled_at
              ? ` · called back ${formatDateTime(callback.handled_at)}${callback.handled_by ? ` by ${callback.handled_by}` : ""}`
              : ""}
          </p>
        </div>
        {!callback.handled_at && callback.can_handle && (
          <Button
            onClick={() =>
              router.post(done.url(callback.uuid), {}, { preserveScroll: true })
            }
            size="sm"
          >
            Mark called back
          </Button>
        )}
      </CardContent>
    </Card>
  );
}

export default function Callbacks({ open, recent }: Props) {
  return (
    <XPage
      description="Customers who asked the shop to ring them, oldest first."
      title="Call-backs"
    >
      <div className="flex flex-col gap-3">
        {open.length === 0 && (
          <p className="text-muted-foreground text-sm">
            Nobody is waiting for a call back.
          </p>
        )}
        {open.map((callback) => (
          <CallbackCard callback={callback} key={callback.uuid} />
        ))}
      </div>
      {recent.length > 0 && (
        <>
          <h2 className="mt-6 mb-3 font-medium">Recently called back</h2>
          <div className="flex flex-col gap-3">
            {recent.map((callback) => (
              <CallbackCard callback={callback} key={callback.uuid} />
            ))}
          </div>
        </>
      )}
    </XPage>
  );
}
