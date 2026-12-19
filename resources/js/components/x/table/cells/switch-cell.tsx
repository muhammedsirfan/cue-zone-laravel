import { Spinner } from "@/components/shadcn/ui/spinner";
import { Switch } from "@/components/shadcn/ui/switch";
import { useCellEditable, useIsCardCell } from "./use-cell-editable";
import { useCellMutation } from "./use-cell-mutation";

export type SwitchCellProps = {
  url: string;
  field: string;
  value: boolean;
  disabled?: boolean;
};

export function SwitchCell({ url, field, value, disabled }: SwitchCellProps) {
  const mutation = useCellMutation<boolean>({ field, url, value });
  const editable = useCellEditable();
  const inCard = useIsCardCell();

  if (inCard) {
    return <span>{mutation.value ? "On" : "Off"}</span>;
  }

  return (
    <div className="flex items-center gap-2">
      <Switch
        aria-label={`Toggle ${field}`}
        checked={mutation.value}
        className="cursor-pointer"
        disabled={disabled || !editable || mutation.processing}
        onCheckedChange={(next) => mutation.save(next)}
      />
      {mutation.processing && (
        <Spinner className="text-muted-foreground size-3.5" />
      )}
    </div>
  );
}
