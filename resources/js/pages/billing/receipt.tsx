import { Printer } from "lucide-react";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { formatDate } from "@/lib/datetime";
import type { Payment } from "./_components/billing-cards";

type Props = {
  payment: Payment & { notes: string | null };
  vendor: {
    name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
  };
  plan: string;
  issuer: string;
};

function Line({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex justify-between gap-4 border-b py-2 text-sm">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-end font-medium">{value}</span>
    </div>
  );
}

export default function PaymentReceipt({
  payment,
  vendor,
  plan,
  issuer,
}: Props) {
  return (
    <XPage
      actions={
        <Button onClick={() => window.print()} variant="outline">
          <Printer /> Print / save as PDF
        </Button>
      }
      title={`Receipt ${payment.receipt_number}`}
    >
      <Card className="mx-auto w-full max-w-2xl">
        <CardContent className="flex flex-col gap-6 p-8">
          <div className="flex items-start justify-between gap-4">
            <div>
              <h1 className="text-xl font-semibold">{issuer}</h1>
              <p className="text-muted-foreground text-sm">Payment receipt</p>
            </div>
            <div className="text-end text-sm">
              <div className="font-semibold">{payment.receipt_number}</div>
              <div>{formatDate(payment.paid_on)}</div>
            </div>
          </div>

          <div className="text-sm">
            <div className="text-muted-foreground">Received from</div>
            <div className="font-medium">{vendor.name}</div>
            {[vendor.contact_name, vendor.email, vendor.phone, vendor.address]
              .filter(Boolean)
              .map((line) => (
                <div key={line}>{line}</div>
              ))}
          </div>

          <div>
            <Line label="Plan" value={`${plan} (monthly)`} />
            <Line
              label="Period"
              value={`${formatDate(payment.period_from)} – ${formatDate(payment.period_to)}`}
            />
            <Line
              label="Method"
              value={`${payment.method}${payment.reference ? ` · ${payment.reference}` : ""}`}
            />
            {payment.notes ? (
              <Line label="Notes" value={payment.notes} />
            ) : null}
            <div className="flex justify-between gap-4 py-3 text-lg font-semibold">
              <span>Amount paid</span>
              <span>
                {payment.currency} {payment.amount}
              </span>
            </div>
          </div>
        </CardContent>
      </Card>
    </XPage>
  );
}
