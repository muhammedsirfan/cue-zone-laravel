import { Head } from "@inertiajs/react";
import { Printer } from "lucide-react";
import { QrImage } from "@/components/project/qr-image";
import { Button } from "@/components/shadcn/ui/button";
import { formatDate, formatDateTime } from "@/lib/datetime";

type Row = { label: string; value: string };

type Item = {
  uuid: string;
  label: string;
  identifier: string | null;
  accessories: string[];
  condition_notes: string | null;
  problem: string | null;
};

type Props = {
  ticket: {
    uuid: string;
    number: string;
    service_type: string;
    item_identifier_label: string;
    created_at: string;
    created_by: string | null;
    expected_delivery_on: string | null;
    custom_fields: Row[];
    customer: { name: string; phone: string };
    items: Item[];
    qr: { url: string; svg: string };
  };
  shop: {
    name: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    tax_number: string | null;
    logo: string | null;
    terms: string | null;
  };
};

function Rows({ rows }: { rows: Row[] }) {
  return (
    <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
      {rows.map((row) => (
        <div className="contents" key={row.label}>
          <dt className="text-neutral-600">{row.label}</dt>
          <dd className="font-medium">{row.value || "—"}</dd>
        </div>
      ))}
    </dl>
  );
}

/** The check-in receipt the customer keeps; its QR is their tracking link. */
export default function Receipt({ ticket, shop }: Props) {
  return (
    <>
      <Head title={`Receipt ${ticket.number}`} />
      <main className="mx-auto flex min-h-svh max-w-3xl flex-col gap-6 bg-white p-8 text-black">
        <Button
          className="self-end print:hidden"
          onClick={() => window.print()}
          variant="outline"
        >
          <Printer /> Print / save as PDF
        </Button>

        <header className="flex items-start justify-between gap-6 border-b pb-4">
          <div className="flex items-start gap-3">
            {shop.logo && (
              <img
                alt=""
                className="size-14 object-contain"
                height={56}
                src={shop.logo}
                width={56}
              />
            )}
            <div className="text-sm">
              <h1 className="text-xl font-semibold">{shop.name}</h1>
              {shop.address && <p>{shop.address}</p>}
              <p>{[shop.phone, shop.email].filter(Boolean).join(" · ")}</p>
              {shop.tax_number && <p>Tax no. {shop.tax_number}</p>}
            </div>
          </div>
          <div className="text-end text-sm">
            <p className="text-neutral-600">Receipt · {ticket.service_type}</p>
            <p className="text-lg font-bold">{ticket.number}</p>
            <p>{formatDateTime(ticket.created_at)}</p>
          </div>
        </header>

        <section className="grid gap-6 md:grid-cols-[1fr_auto]">
          <div className="flex flex-col gap-4">
            <Rows
              rows={[
                { label: "Customer", value: ticket.customer.name },
                { label: "Phone", value: ticket.customer.phone },
              ]}
            />
            <div className="flex flex-col gap-3">
              {ticket.items.map((item) => (
                <div className="border-s-2 ps-3 text-sm" key={item.uuid}>
                  <p className="font-medium">{item.label}</p>
                  {item.identifier && (
                    <p>
                      {ticket.item_identifier_label}: {item.identifier}
                    </p>
                  )}
                  {item.problem && (
                    <p className="whitespace-pre-line">{item.problem}</p>
                  )}
                  {item.condition_notes && (
                    <p className="text-neutral-600">
                      Condition: {item.condition_notes}
                    </p>
                  )}
                  {item.accessories.length > 0 && (
                    <p className="text-neutral-600">
                      With: {item.accessories.join(", ")}
                    </p>
                  )}
                </div>
              ))}
            </div>
            {ticket.custom_fields.length > 0 && (
              <Rows rows={ticket.custom_fields} />
            )}
            <Rows
              rows={[
                {
                  label: "Expected ready",
                  value: ticket.expected_delivery_on
                    ? formatDate(ticket.expected_delivery_on)
                    : "",
                },
                { label: "Received by", value: ticket.created_by ?? "" },
              ]}
            />
          </div>
          <div className="flex flex-col items-center gap-1 text-center text-xs">
            <QrImage
              className="size-36"
              label={`Track ${ticket.number}`}
              svg={ticket.qr.svg}
            />
            <p>Scan to track your service</p>
          </div>
        </section>

        {shop.terms && (
          <section className="border-t pt-4 text-xs whitespace-pre-line">
            {shop.terms}
          </section>
        )}

        <footer className="mt-8 grid grid-cols-2 gap-12 text-sm">
          <p className="border-t pt-2">Customer signature</p>
          <p className="border-t pt-2">For {shop.name}</p>
        </footer>
      </main>
    </>
  );
}
