import { Head } from "@inertiajs/react";
import { Printer } from "lucide-react";
import { QrImage } from "@/components/project/qr-image";
import { Button } from "@/components/shadcn/ui/button";
import { formatDate, formatDateTime } from "@/lib/datetime";

type Row = { label: string; value: string };

type Props = {
  ticket: {
    uuid: string;
    number: string;
    problem: string;
    created_at: string;
    created_by: string | null;
    expected_delivery_on: string | null;
    visit_details: Row[];
    customer: { name: string; phone: string };
    device: {
      code: string;
      label: string;
      serial: string | null;
      details: Row[];
      qr: { url: string; svg: string };
    };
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

export default function JobCard({ ticket, shop }: Props) {
  const device: Row[] = [
    {
      label: "Device",
      value: `${ticket.device.code} · ${ticket.device.label}`,
    },
    ...(ticket.device.serial
      ? [{ label: "Serial", value: ticket.device.serial }]
      : []),
    ...ticket.device.details,
  ];

  return (
    <>
      <Head title={`Job card ${ticket.number}`} />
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
            <p className="text-neutral-600">Job card</p>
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
            <Rows rows={device} />
            {ticket.visit_details.length > 0 && (
              <Rows rows={ticket.visit_details} />
            )}
            <div className="text-sm">
              <p className="text-neutral-600">Reported problem</p>
              <p className="font-medium whitespace-pre-line">
                {ticket.problem}
              </p>
            </div>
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
              label={ticket.device.code}
              svg={ticket.device.qr.svg}
            />
            <p>Scan to check status</p>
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
