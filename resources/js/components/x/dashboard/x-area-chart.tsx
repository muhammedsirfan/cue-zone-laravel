import { cn } from "cn";
import { useId } from "react";

export type XChartPoint = {
  label: string;
  value: number;
};

type XAreaChartProps = {
  data: XChartPoint[];
  /** Rendered height in px (width is always fluid). */
  height?: number;
  /** Colour the line/fill via `text-*`; defaults to the theme primary. */
  className?: string;
};

const VIEWBOX_WIDTH = 600;
const PADDING = 8;

/**
 * A dependency-free area + line chart drawn with inline SVG. Fluid width, fixed
 * height, theme-aware (uses `currentColor`, so set a `text-*` class to recolour).
 * Swap for a charting library later if you need axes/tooltips/legends.
 */
export function XAreaChart({ data, height = 160, className }: XAreaChartProps) {
  const gradientId = useId();

  if (data.length === 0) {
    return (
      <div
        className="text-muted-foreground flex items-center justify-center text-xs"
        style={{ height }}
      >
        No data
      </div>
    );
  }

  const values = data.map((point) => point.value);
  const max = Math.max(...values);
  const min = Math.min(...values);
  const range = max - min || 1;
  const stepX =
    data.length > 1 ? (VIEWBOX_WIDTH - PADDING * 2) / (data.length - 1) : 0;

  const points = data.map((point, index) => {
    const x = PADDING + index * stepX;
    const y =
      PADDING + (1 - (point.value - min) / range) * (height - PADDING * 2);
    return { x, y };
  });

  const line = points
    .map((point, index) => `${index === 0 ? "M" : "L"} ${point.x} ${point.y}`)
    .join(" ");
  const baseline = height - PADDING;
  const lastPoint = points.at(-1) ?? { x: PADDING, y: baseline };
  const area = `${line} L ${lastPoint.x} ${baseline} L ${points[0].x} ${baseline} Z`;

  return (
    <svg
      aria-label="Trend chart"
      className={cn("text-primary w-full", className)}
      preserveAspectRatio="none"
      role="img"
      style={{ height }}
      viewBox={`0 0 ${VIEWBOX_WIDTH} ${height}`}
    >
      <defs>
        <linearGradient id={gradientId} x1="0" x2="0" y1="0" y2="1">
          <stop offset="0%" stopColor="currentColor" stopOpacity={0.25} />
          <stop offset="100%" stopColor="currentColor" stopOpacity={0} />
        </linearGradient>
      </defs>
      <path d={area} fill={`url(#${gradientId})`} stroke="none" />
      <path
        d={line}
        fill="none"
        stroke="currentColor"
        strokeLinecap="round"
        strokeLinejoin="round"
        strokeWidth={2}
        vectorEffect="non-scaling-stroke"
      />
    </svg>
  );
}
