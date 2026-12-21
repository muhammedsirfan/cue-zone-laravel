import { Head } from "@inertiajs/react";
import { Printer } from "lucide-react";
import { useState } from "react";
import { QrImage } from "@/components/project/qr-image";
import { Button } from "@/components/shadcn/ui/button";
import { formatDate } from "@/lib/datetime";

type Props = {
  labelDefault: { design: string; stock: [number, number] } | null;
  presets: [number, number][];
  logo: string | null;
  brandColor: string;
  ticket: {
    number: string;
    customer: string;
    items: { label: string; identifier: string | null }[];
    created_at: string;
    qr: { svg: string };
  };
  shop: { name: string | null };
};

const stocks: [number, number][] = [[50, 25], [50, 50], [60, 40], [80, 50]];
const designs = ["Standard", "Private", "QR only"];
const black = /#000000\b|#000\b/giu;
const color = /^#[0-9a-f]{6}$/iu;

export default function Label({ ticket, shop, presets, brandColor, logo, labelDefault }: Props) {
  const sizes = [...presets, ...stocks];
  const preferred = labelDefault?.stock ?? presets[0] ?? [60, 40];
  const initial = sizes.findIndex(([w, h]) => preferred[0] === w && preferred[1] === h);
  const [preset, setPreset] = useState(initial < 0 ? presets.length + 2 : initial);
  const [width, height] = sizes[preset];
  const [design, setDesign] = useState(labelDefault?.design ?? "Standard");
  const [branded, setBranded] = useState(false);
  const [copies, setCopies] = useState(1);
  const [selected, setSelected] = useState(ticket.items.map(() => true));
  const count = selected.filter(Boolean).length * copies;
  const onlyQr = design === "QR only";
  const qrSize = Math.min(height - 4, onlyQr ? width - 4 : width * 0.43);
  const svg = branded && color.test(brandColor)
    ? ticket.qr.svg.replace(black, brandColor)
    : ticket.qr.svg;

  return (
    <>
      <Head title={`Labels ${ticket.number}`} />
      <style>{`@media print {
        @page { size: ${width}mm ${height}mm; margin: 0 }
        .item-label { break-inside: avoid; print-color-adjust: exact }
        .item-label + .item-label { break-before: page }
      }`}</style>
      <main className="min-h-svh bg-white p-6 text-black print:min-h-0 print:p-0">
        <section className="mx-auto mb-6 max-w-lg space-y-4 rounded-xl border p-5 text-sm print:hidden">
          <h1 className="text-lg font-semibold">Item labels / {ticket.number}</h1>
          <div className="flex flex-wrap gap-4">
            <label>
              Stock{" "}
              <select className="rounded border p-1" value={preset} onChange={e => setPreset(Number(e.target.value))}>
                {sizes.map(([w, h], i) => (
                  <option key={i} value={i}>{i < presets.length ? "Shop " : ""}{w} x {h} mm</option>
                ))}
              </select>
            </label>
            <label>
              Design{" "}
              <select className="rounded border p-1" value={design} onChange={e => setDesign(e.target.value)}>
                {designs.map(name => <option key={name}>{name}</option>)}
              </select>
            </label>
            <label>
              Copies{" "}
              <select className="rounded border p-1" value={copies} onChange={e => setCopies(Number(e.target.value))}>
                {Array.from({length: 10}, (_, i) => <option key={i}>{i + 1}</option>)}
              </select>
            </label>
          </div>
          <label className="flex items-center gap-2">
            <input type="checkbox" checked={branded} onChange={e => setBranded(e.target.checked)} />
            Use shop colour and logo where space allows
          </label>
          <fieldset className="space-y-2">
            <legend className="mb-2 font-medium">Items to print</legend>
            {ticket.items.map((item, i) => (
              <label key={i} className="flex items-center gap-2">
                <input type="checkbox" checked={selected[i]} onChange={() => setSelected(prev => prev.map((v, j) => i === j ? !v : v))} />
                {i + 1}. {item.label} {item.identifier}
              </label>
            ))}
          </fieldset>
          <p>Choose matching paper in the printer dialog. Use 100% scale and turn off headers and footers.</p>
          <Button disabled={!count} onClick={() => window.print()}>
            <Printer /> Print {count} {count === 1 ? "label" : "labels"}
          </Button>
        </section>
        {ticket.items.map((item, i) => selected[i] && Array.from({length: copies}, (_, copy) => (
          <div
            key={i + "-" + copy}
            className="item-label mx-auto mb-4 flex items-center justify-center gap-[1.5mm] overflow-hidden p-[1mm] ring-1 ring-neutral-300 print:m-0 print:ring-0"
            style={{ width: width + "mm", height: height + "mm", fontSize: height < 32 ? "7pt" : "8pt", lineHeight: 1.2 }}
          >
            <div className="shrink-0" style={{ width: qrSize + "mm", height: qrSize + "mm" }}>
              <QrImage className="size-full" label={ticket.number} svg={svg} />
            </div>
            {!onlyQr && (
              <div className="min-w-0 flex-1">
                {branded && logo && height >= 40 && <img alt="" src={logo} className="mb-1 h-[6mm] max-w-full object-contain" />}
                <p className="break-all font-bold">{ticket.number}</p>
                <p>Item {i + 1} of {ticket.items.length}</p>
                <p className="truncate">{item.label}</p>
                {design === "Standard" && (
                  <>
                    <p className="truncate font-mono">{item.identifier}</p>
                    {height >= 32 && <p className="truncate">{ticket.customer}</p>}
                  </>
                )}
                {height >= 32 && (
                  <>
                    <p className="truncate">{shop.name}</p>
                    <p>{formatDate(ticket.created_at)}</p>
                  </>
                )}
              </div>
            )}
          </div>
        )))}
      </main>
    </>
  );
}
