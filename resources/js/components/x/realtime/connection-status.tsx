import { useConnectionStatus } from "@laravel/echo-react";
import { cn } from "cn";
import { Badge } from "@/components/shadcn/ui/badge";
import { useHasMounted } from "@/hooks/use-has-mounted";

type ConnectionStatus =
  | "connected"
  | "connecting"
  | "reconnecting"
  | "disconnected"
  | "failed";

const STATUS_META: Record<
  ConnectionStatus,
  { label: string; dot: string; variant: "secondary" | "destructive" }
> = {
  connected: { dot: "bg-emerald-500", label: "Live", variant: "secondary" },
  connecting: {
    dot: "bg-amber-500",
    label: "Connecting",
    variant: "secondary",
  },
  disconnected: {
    dot: "bg-muted-foreground",
    label: "Offline",
    variant: "secondary",
  },
  failed: { dot: "bg-destructive", label: "Offline", variant: "destructive" },
  reconnecting: {
    dot: "bg-amber-500",
    label: "Reconnecting",
    variant: "secondary",
  },
};

function ConnectionStatusBadge({ className }: { className?: string }) {
  const status = useConnectionStatus() as ConnectionStatus;
  const meta = STATUS_META[status] ?? STATUS_META.disconnected;

  return (
    <Badge className={cn("gap-1.5", className)} variant={meta.variant}>
      <span
        className={cn(
          "size-1.5 rounded-full",
          meta.dot,
          (status === "connecting" || status === "reconnecting") &&
            "animate-pulse"
        )}
      />
      {meta.label}
    </Badge>
  );
}

/**
 * Live Reverb connection indicator. Reusable anywhere (e.g. the app header) to
 * surface whether realtime updates are currently flowing.
 *
 * Client-only: `useConnectionStatus` opens the Echo connection during render,
 * so the badge is gated behind mount to stay SSR-safe.
 */
export function ConnectionStatus({ className }: { className?: string }) {
  const mounted = useHasMounted();

  return mounted ? <ConnectionStatusBadge className={className} /> : null;
}
