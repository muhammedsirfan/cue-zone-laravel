import type { ReactNode } from "react";
import {
  type DropdownLoader,
  type DropdownOption,
  type DropdownValue,
  XDropdown,
} from "@/components/x/components/x-dropdown";
import { useXField } from "../use-x-field";

type XFormDropdownProps<T extends DropdownValue> = {
  name: string;
  label?: string;
  description?: string;
  required?: boolean;
  disabled?: boolean;
  multiple?: boolean;
  placeholder?: string;
  searchPlaceholder?: string;
  emptyMessage?: string;
  wrapperClassName?: string;
  className?: string;
  options?: DropdownOption<T>[];
  initialOptions?: DropdownOption<T>[];
  onLoad?: DropdownLoader<T>;
  url?: string;
  /** Offer an "Add <query>" row when the search matches nothing. */
  onCreate?: (label: string) => DropdownOption<T> | Promise<DropdownOption<T>>;
  createLabel?: string;
  /** Show an explicit clear button (single select only). */
  clearable?: boolean;
  /** Copy for a failed async load and its retry button. */
  loadErrorMessage?: string;
  retryLabel?: string;
  // biome-ignore lint/suspicious/noExplicitAny: raw API rows are caller-shaped
  transform?: (rows: any[]) => DropdownOption<T>[];
  renderOption?: (option: DropdownOption<T>) => ReactNode;
};

/**
 * Form-bound unified dropdown (single or multi). Delegates all UI to `XDropdown`
 * and binds `data[name]` (path-aware) with Precognition validation on change.
 */
export function XFormDropdown<T extends DropdownValue = DropdownValue>({
  name,
  multiple,
  disabled,
  ...rest
}: XFormDropdownProps<T>) {
  const field = useXField<T | T[] | null>(name);

  if (multiple) {
    return (
      <XDropdown<T>
        {...rest}
        disabled={disabled || field.processing}
        error={field.error}
        multiple
        onChange={field.setValueAndValidate}
        value={Array.isArray(field.value) ? field.value : []}
      />
    );
  }

  return (
    <XDropdown<T>
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      onChange={field.setValueAndValidate}
      value={(field.value as T | null) ?? null}
    />
  );
}
