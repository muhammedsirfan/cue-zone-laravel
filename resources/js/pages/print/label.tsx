import { Head } from "@inertiajs/react";
import { Printer } from "lucide-react";
import { QrImage } from "@/components/project/qr-image";
import { Button } from "@/components/shadcn/ui/button";
import { formatDate } from "@/lib/datetime";

type Props = {
  ticket: {
    uuid: string;
    number: string;
    customer: string;
    items: { label: string; identifier: string | null }[];
    created_at: string;
    qr: { url: string; svg: string };
  };
  shop: { name: string | null; phone: string | null };
};

/** The label stuck on the item. Its QR opens the ticket for the shop's staff only. */
export default function Label({ ticket, shop }: Props) {
  return (
    <>
      <Head title={`Label ${ticket.number}`} />
      <main className="mx-auto flex min-h-svh flex-col items-center gap-4 bg-white p-8 text-black">
        <Button
          className="print:hidden"
          onClick={() => window.print()}
          variant="outline"
        >
          <Printer /> Print label
        </Button>
        <div className="flex w-80 items-center gap-3 rounded-md border p-3">
          <QrImage
            className="size-28 shrink-0"
            label={ticket.number}
            svg={ticket.qr.svg}
          />
          <div className="min-w-0 text-sm">
            <p className="text-lg font-bold">{ticket.number}</p>
            <p className="truncate">{ticket.customer}</p>
            {ticket.items.map((item) => (
              <p className="truncate text-xs" key={item.label}>
                {item.label}
                {item.identifier ? ` · ${item.identifier}` : ""}
              </p>
            ))}
            <p className="text-xs text-neutral-600">
              {formatDate(ticket.created_at)} · {shop.name}
            </p>
          </div>
        </div>
      </main>
    </>
  );
}
