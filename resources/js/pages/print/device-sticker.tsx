import { Head } from "@inertiajs/react";
import { Printer } from "lucide-react";
import { QrImage } from "@/components/project/qr-image";
import { Button } from "@/components/shadcn/ui/button";

type Props = {
  device: {
    uuid: string;
    code: string;
    label: string;
    qr: { url: string; svg: string };
  };
  shop: { name: string; phone: string | null };
};

export default function DeviceSticker({ device, shop }: Props) {
  return (
    <>
      <Head title={`Sticker ${device.code}`} />
      <main className="flex min-h-svh flex-col items-center gap-6 bg-white p-6 text-black">
        <Button
          className="print:hidden"
          onClick={() => window.print()}
          variant="outline"
        >
          <Printer /> Print sticker
        </Button>
        <section className="flex w-64 flex-col items-center gap-1 rounded-lg border border-black p-3 text-center print:rounded-none">
          <p className="text-sm font-semibold">{shop.name}</p>
          <QrImage
            className="size-44"
            label={device.code}
            svg={device.qr.svg}
          />
          <p className="font-mono text-lg font-bold tracking-wide">
            {device.code}
          </p>
          <p className="line-clamp-1 text-xs">{device.label}</p>
          <p className="text-[10px]">Scan to check service status</p>
          {shop.phone && <p className="text-[10px]">{shop.phone}</p>}
        </section>
      </main>
    </>
  );
}
