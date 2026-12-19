import { motion, useReducedMotion } from "motion/react";
import type { ReactNode } from "react";
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XAreaChart, type XChartPoint } from "./x-area-chart";

type XChartCardProps = {
  title: string;
  description?: string;
  data: XChartPoint[];
  /** Right-aligned header slot (e.g. a range selector or badge). */
  action?: ReactNode;
  /** Chart height in px. */
  height?: number;
  /** Recolour the chart via a `text-*` class. */
  chartClassName?: string;
  footer?: ReactNode;
  /**
   * Position among sibling dashboard cards. Staggers the entrance animation so
   * the card cascades in after the stat row. Defaults to 0.
   */
  index?: number;
  className?: string;
};

/**
 * A card wrapping the dependency-free {@link XAreaChart}. Reusable dashboard
 * widget: pass a `{ label, value }[]` series (usually from the server).
 *
 * Animates in with a snappy fade-rise (staggered by `index`), disabled when the
 * user prefers reduced motion. The chart line draws itself in — see {@link XAreaChart}.
 */
export function XChartCard({
  title,
  description,
  data,
  action,
  height,
  chartClassName,
  footer,
  index = 0,
  className,
}: XChartCardProps) {
  const prefersReduced = useReducedMotion();

  return (
    <motion.div
      animate={{ opacity: 1, y: 0 }}
      className={className}
      initial={prefersReduced ? false : { opacity: 0, y: 12 }}
      transition={{
        delay: prefersReduced ? 0 : index * 0.06,
        duration: 0.25,
        ease: "easeOut",
      }}
    >
      <Card>
        <CardHeader>
          <CardTitle>{title}</CardTitle>
          {description && <CardDescription>{description}</CardDescription>}
          {action && <CardAction>{action}</CardAction>}
        </CardHeader>
        <CardContent className="flex flex-col gap-3">
          <XAreaChart className={chartClassName} data={data} height={height} />
          {data.length > 0 && (
            <div className="text-muted-foreground flex justify-between text-[10px]">
              {data.map((point) => (
                <span key={point.label}>{point.label}</span>
              ))}
            </div>
          )}
          {footer}
        </CardContent>
      </Card>
    </motion.div>
  );
}
