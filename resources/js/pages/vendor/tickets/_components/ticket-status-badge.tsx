import { Badge } from "@/components/shadcn/ui/badge";

const CLOSED = new Set(["cancelled"]);
const ATTENTION = new Set(["approval"]);

function variantFor(status: string): "outline" | "destructive" | "secondary" {
  if (CLOSED.has(status)) {
    return "outline";
  }

  return ATTENTION.has(status) ? "destructive" : "secondary";
}

export function TicketStatusBadge({
  status,
  label,
}: {
  status: string;
  label: string;
}) {
  return <Badge variant={variantFor(status)}>{label}</Badge>;
}
