import { Badge } from "@/components/shadcn/ui/badge";

export function TicketFlags({
  on_hold,
  overdue,
}: {
  on_hold: boolean;
  overdue: boolean;
}) {
  return (
    <span className="flex flex-wrap gap-1">
      {overdue && <Badge variant="destructive">Overdue</Badge>}
      {on_hold && <Badge variant="outline">On hold</Badge>}
    </span>
  );
}
