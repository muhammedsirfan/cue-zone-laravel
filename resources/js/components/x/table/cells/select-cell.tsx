import { Spinner } from "@/components/shadcn/ui/spinner";
import { XDropdown } from "@/components/x/components/x-dropdown";
import { useCellEditable, useIsCardCell } from "./use-cell-editable";
import { useCellMutation } from "./use-cell-mutation";

export type SelectCellOption = {
  label: string;
  value: string;
};

export type SelectCellProps = {
  /** The column's name, announced for the dropdown since a cell shows no label. */
  label: string;
  url: string;
  field: string;
  value: string;
  options: SelectCellOption[];
  placeholder?: string;
};

export function SelectCell({
  label,
  url,
  field,
  value,
  options,
  placeholder,
}: SelectCellProps) {
  const mutation = useCellMutation<string>({ field, url, value });
  const editable = useCellEditable();
  const inCard = useIsCardCell();

  if (inCard) {
    const current = options.find(
      (option) => option.value === mutation.value
    )?.label;

    return <span>{current ?? mutation.value}</span>;
  }

  return (
    <div className="flex items-center gap-2" data-density="compact">
      <XDropdown<string>
        ariaLabel={label}
        className="h-8"
        disabled={!editable || mutation.processing}
        onChange={(next) => {
          // Ignore no-op / cleared re-selects so we never save an empty value.
          if (next && next !== mutation.value) {
            mutation.save(next);
          }
        }}
        options={options}
        placeholder={placeholder ?? "Select..."}
        value={mutation.value}
        wrapperClassName="min-w-40"
      />
      {mutation.processing && (
        <Spinner className="text-muted-foreground size-3.5 shrink-0" />
      )}
    </div>
  );
}
