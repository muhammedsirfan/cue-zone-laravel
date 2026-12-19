import { Link, router } from "@inertiajs/react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { index, show, transition } from "@/generated/routes/vendor/tickets";
import { TicketFlags } from "./_components/ticket-flags";

type Move = { to: string; label: string; blocked_by: string[] };

type Card_ = {
  uuid: string;
  number: string;
  version: number;
  customer: string;
  device: string;
  assignee: string | null;
  priority: string;
  priority_label: string;
  on_hold: boolean;
  overdue: boolean;
  moves: Move[];
};

type Column = { status: string; label: string; tickets: Card_[] };

function BoardCard({ ticket }: { ticket: Card_ }) {
  return (
    <Card size="sm">
      <CardContent className="flex flex-col gap-2 text-sm">
        <div className="flex items-center justify-between gap-2">
          <Link className="font-medium underline" href={show.url(ticket.uuid)}>
            {ticket.number}
          </Link>
          {ticket.priority !== "normal" && (
            <Badge variant="secondary">{ticket.priority_label}</Badge>
          )}
        </div>
        <p>{ticket.device}</p>
        <p className="text-muted-foreground">
          {ticket.customer} · {ticket.assignee ?? "Unassigned"}
        </p>
        <TicketFlags {...ticket} />
        {ticket.moves.map((move) => (
          <div className="flex flex-col gap-1" key={move.to}>
            <Button
              disabled={move.blocked_by.length > 0}
              onClick={() =>
                router.post(
                  transition.url(ticket.uuid),
                  { status: move.to, version: ticket.version },
                  { preserveScroll: true }
                )
              }
              size="sm"
              variant="outline"
            >
              {move.label}
            </Button>
            {move.blocked_by.length > 0 && (
              <span className="text-muted-foreground text-xs">
                {move.blocked_by.join(" ")}
              </span>
            )}
          </div>
        ))}
      </CardContent>
    </Card>
  );
}

export default function Board({ columns }: { columns: Column[] }) {
  return (
    <XPage
      breadcrumbs={[{ href: index.url(), label: "Tickets" }, { label: "Board" }]}
    >
      <div className="flex gap-3 overflow-x-auto pb-4">
        {columns.map((column) => (
          <section
            aria-label={column.label}
            className="flex w-64 shrink-0 flex-col gap-2"
            key={column.status}
          >
            <h2 className="flex justify-between font-medium text-sm">
              {column.label}
              <span className="text-muted-foreground">
                {column.tickets.length}
              </span>
            </h2>
            {column.tickets.map((ticket) => (
              <BoardCard key={ticket.uuid} ticket={ticket} />
            ))}
          </section>
        ))}
      </div>
    </XPage>
  );
}
