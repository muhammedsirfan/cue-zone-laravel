import type { TagsLoader } from "@/components/x/components/x-tags";
import { XTags } from "@/components/x/components/x-tags";
import { useXField } from "../use-x-field";

type XFormTagsProps = {
  name: string;
  label?: string;
  description?: string;
  required?: boolean;
  disabled?: boolean;
  placeholder?: string;
  maxTags?: number;
  allowDuplicates?: boolean;
  /** Static autocomplete suggestions. */
  options?: string[];
  /** Async suggestions with search + pagination. */
  onLoad?: TagsLoader;
  /** Convenience: fetch suggestions from `?q=<query>&page=<page>`. */
  url?: string;
  // biome-ignore lint/suspicious/noExplicitAny: raw API rows are caller-shaped
  transform?: (rows: any[]) => string[];
  wrapperClassName?: string;
  className?: string;
};

/**
 * Form-bound tag input: reads/writes a string[] on `data[name]`, shows
 * `errors[name]`, and validates on change. Delegates all UI to `XTags`
 * (static or async paginated autocomplete).
 */
export function XFormTags({ name, disabled, ...rest }: XFormTagsProps) {
  const field = useXField<string[]>(name);

  return (
    <XTags
      {...rest}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      onChange={field.setValueAndValidate}
      value={Array.isArray(field.value) ? field.value : []}
    />
  );
}
