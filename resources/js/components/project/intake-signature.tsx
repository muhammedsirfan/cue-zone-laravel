import { type PointerEvent, useRef, useState } from "react";
import { useXField } from "@/components/x/form/use-x-field";

export function IntakeSignature() {
  const signature = useXField<string>("intake_signature");
  const drawing = useRef<number | null>(null);
  const path = useRef(signature.value ?? "");
  const [preview, setPreview] = useState(path.current);

  function point(event: PointerEvent<SVGSVGElement>, command: "M" | "L") {
    const bounds = event.currentTarget.getBoundingClientRect();
    const x = Math.round((400 * (event.clientX - bounds.left)) / bounds.width);
    const y = Math.round((120 * (event.clientY - bounds.top)) / bounds.height);
    if (x < 0 || y < 0 || x > 400 || y > 120 || path.current.length > 19990) {
      return;
    }
    path.current += command + x + " " + y;
    setPreview(path.current);
  }

  function finish() {
    drawing.current = null;
    signature.setValue(path.current);
  }

  return (
    <div className="col-span-full space-y-2">
      <p className="text-sm font-medium">Customer signature (optional)</p>
      <svg
        aria-label="Draw a signature for the intake receipt"
        className="w-full max-w-md touch-none rounded-md border bg-white text-black"
        onLostPointerCapture={finish}
        onPointerDown={(event) => {
          if (!event.isPrimary) return;
          event.currentTarget.setPointerCapture(event.pointerId);
          drawing.current = event.pointerId;
          point(event, "M");
        }}
        onPointerMove={(event) => {
          if (drawing.current === event.pointerId) point(event, "L");
        }}
        role="img"
        viewBox="0 0 400 120"
      >
        <title>Customer signature</title>
        <path d={preview} fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
      </svg>
      <button
        className="text-sm underline"
        onClick={() => {
          path.current = "";
          setPreview("");
          finish();
        }}
        type="button"
      >
        Clear signature
      </button>
    </div>
  );
}
