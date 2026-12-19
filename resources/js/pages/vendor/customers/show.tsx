import { Link } from "@inertiajs/react";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { index } from "@/generated/routes/vendor/customers";
import { show as showDevice } from "@/generated/routes/vendor/devices";

type Device = {
  uuid: string;
  code: string;
  label: string;
  serial: string | null;
  tickets_count: number;
};

type Props = {
  customer: { uuid: string; name: string; phone: string; email: string | null };
  devices: Device[];
};

export default function ShowCustomer({ customer, devices }: Props) {
  return (
    <XPage
      breadcrumbs={[
        { href: index.url(), label: "Customers" },
        { label: customer.name },
      ]}
      description={[customer.phone, customer.email].filter(Boolean).join(" · ")}
    >
      <h2 className="mb-3 font-medium">Devices</h2>
      <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        {devices.map((device) => (
          <Link href={showDevice.url(device.uuid)} key={device.uuid}>
            <Card className="hover:bg-muted transition-colors">
              <CardContent>
                <p className="font-medium">{device.label}</p>
                <p className="text-muted-foreground text-sm">
                  {device.code}
                  {device.serial ? ` · ${device.serial}` : ""} ·{" "}
                  {device.tickets_count} visits
                </p>
              </CardContent>
            </Card>
          </Link>
        ))}
      </div>
    </XPage>
  );
}
