import { Badge } from "@/components/shadcn/ui/badge";

const VARIANTS: Record<
  string,
  "default" | "secondary" | "destructive" | "outline"
> = {
  active: "default",
  deactivated: "outline",
  due_soon: "secondary",
  overdue: "destructive",
  suspended: "destructive",
  trial: "secondary",
};

export function VendorStatusBadge({
  status,
  label,
}: {
  status: string;
  label: string;
}) {
  return <Badge variant={VARIANTS[status] ?? "outline"}>{label}</Badge>;
}
