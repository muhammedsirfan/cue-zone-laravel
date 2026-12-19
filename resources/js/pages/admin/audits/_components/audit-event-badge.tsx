import { Badge } from "@/components/shadcn/ui/badge";

type AuditEventVariant = "destructive" | "outline" | "secondary";

const SECURITY_PREFIXES = ["roles.", "permissions.", "impersonation."];
const SECURITY_AUTH_EVENTS = new Set(["auth.failed", "auth.lockout"]);

/**
 * One meaning per variant: destructive = security or permission change,
 * outline = routine authentication, secondary = data changes (created,
 * updated, deleted and the like).
 */
export function auditEventVariant(event: string): AuditEventVariant {
  if (
    SECURITY_AUTH_EVENTS.has(event) ||
    SECURITY_PREFIXES.some((prefix) => event.startsWith(prefix))
  ) {
    return "destructive";
  }

  return event.startsWith("auth.") ? "outline" : "secondary";
}

export function AuditEventBadge({ event }: { event: string }) {
  return <Badge variant={auditEventVariant(event)}>{event}</Badge>;
}
