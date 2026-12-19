import { cn } from "cn";
import { TrendingDown, TrendingUp } from "lucide-react";
import { motion, useReducedMotion } from "motion/react";
import type { ReactNode } from "react";
import {
  Card,
  CardAction,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { StatValue } from "./stat-value";

type XStatCardProps = {
  label: string;
  value: ReactNode;
  icon?: ReactNode;
  description?: string;
  /**
   * Period-over-period change as a percentage. Positive renders green/up,
   * negative red/down. Omit when there's nothing to compare against.
   */
  trend?: number;
  trendLabel?: string;
  /**
   * Position in a grid of cards. Staggers the entrance animation so a row of
   * cards cascades in. Defaults to 0.
   */
  index?: number;
  className?: string;
};

/**
 * A KPI card: label, headline value, optional icon and trend indicator. Feed it
 * server-computed numbers (see `DashboardController`). Reusable across any
 * dashboard — pass `className` to span grid columns.
 *
 * Animates in with a snappy fade-rise (staggered by `index`) and lifts on hover.
 * Both are disabled when the user prefers reduced motion.
 */
export function XStatCard({
  label,
  value,
  icon,
  description,
  trend,
  trendLabel,
  index = 0,
  className,
}: XStatCardProps) {
  const hasTrend = trend !== undefined;
  const isPositive = (trend ?? 0) >= 0;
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
      whileHover={
        prefersReduced
          ? undefined
          : { transition: { duration: 0.15, ease: "easeOut" }, y: -3 }
      }
    >
      <Card className="h-full transition-shadow duration-200 hover:shadow-md">
        <CardHeader>
          <CardTitle className="text-muted-foreground text-xs">
            {label}
          </CardTitle>
          {icon && (
            <CardAction className="text-muted-foreground">{icon}</CardAction>
          )}
        </CardHeader>
        <CardContent className="flex flex-col gap-1">
          <StatValue className="font-heading tracking-tight">{value}</StatValue>
          <div className="flex items-center gap-2">
            {hasTrend && (
              <span
                className={cn(
                  "inline-flex items-center gap-1 text-xs font-medium",
                  isPositive ? "text-emerald-600" : "text-red-600"
                )}
              >
                {isPositive ? (
                  <TrendingUp className="h-3.5 w-3.5" />
                ) : (
                  <TrendingDown className="h-3.5 w-3.5" />
                )}
                {isPositive ? "+" : ""}
                {trend}%{trendLabel ? ` ${trendLabel}` : ""}
              </span>
            )}
            {description && (
              <span className="text-muted-foreground text-xs">
                {description}
              </span>
            )}
          </div>
        </CardContent>
      </Card>
    </motion.div>
  );
}
