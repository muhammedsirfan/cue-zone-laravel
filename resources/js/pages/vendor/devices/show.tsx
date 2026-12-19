import { Link } from "@inertiajs/react";
import { QrImage } from "@/components/project/qr-image";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import { XPage } from "@/components/x/page/x-page";
import { show as showCustomer } from "@/generated/routes/vendor/customers";
import { sticker } from "@/generated/routes/vendor/devices";
import { create, show as showTicket } from "@/generated/routes/vendor/tickets";
import { formatDate } from "@/lib/datetime";
import { TicketStatusBadge } from "../tickets/_components/ticket-status-badge";

type Visit = {
  uuid: string;
  number: string;
  status: string;
  status_label: string;
  problem: string;
  final_amount: string | null;
  assignee: string | null;
  created_at: string;
  closed_at: string | null;
};

type Props = {
  device: {
    uuid: string;
    code: string;
    label: string;
    serial: string | null;
    details: { label: string; value: string }[];
    customer: { uuid: string; name: string; phone: string };
    qr: { url: string; svg: string };
  };
  tickets: Visit[];
  canCreate: boolean;
};

export default function ShowDevice({ device, tickets, canCreate }: Props) {
  return (
    <XPage
      actions={
        canCreate && (
          <Button
            render={
              <Link href={create.url({ query: { device: device.uuid } })} />
            }
          >
            New visit
          </Button>
        )
      }
      breadcrumbs={[
        {
          href: showCustomer.url(device.customer.uuid),
          label: device.customer.name,
        },
        { label: device.code },
      ]}
      description={`${device.label}${device.serial ? ` · ${device.serial}` : ""}`}
    >
      <div className="grid gap-4 lg:grid-cols-3">
        <Card>
          <CardHeader>
            <CardTitle>Details</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="flex flex-col gap-2 text-sm">
              {device.details.map((row) => (
                <div key={row.label}>
                  <dt className="text-muted-foreground">{row.label}</dt>
                  <dd>{row.value || "—"}</dd>
                </div>
              ))}
            </dl>
            <div className="mt-4 flex flex-col items-center gap-2">
              <QrImage
                className="size-36"
                label={device.code}
                svg={device.qr.svg}
              />
              <Button
                render={
                  <a
                    href={sticker.url(device.uuid)}
                    rel="noopener"
                    target="_blank"
                  />
                }
                size="sm"
                variant="outline"
              >
                Print sticker
              </Button>
            </div>
          </CardContent>
        </Card>
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>Service history</CardTitle>
          </CardHeader>
          <CardContent>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Ticket</TableHead>
                  <TableHead>Problem</TableHead>
                  <TableHead>Status</TableHead>
                  <TableHead>Received</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {tickets.map((ticket) => (
                  <TableRow key={ticket.uuid}>
                    <TableCell>
                      <Link
                        className="underline"
                        href={showTicket.url(ticket.uuid)}
                      >
                        {ticket.number}
                      </Link>
                    </TableCell>
                    <TableCell className="max-w-64 truncate">
                      {ticket.problem}
                    </TableCell>
                    <TableCell>
                      <TicketStatusBadge
                        label={ticket.status_label}
                        status={ticket.status}
                      />
                    </TableCell>
                    <TableCell>{formatDate(ticket.created_at)}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      </div>
    </XPage>
  );
}
