import { XFormInput } from "./x-form-input";
import { XFormRepeater } from "./x-form-repeater";

type XFormKeyValueProps = {
  name: string;
  label?: string;
  keyLabel?: string;
  valueLabel?: string;
  keyPlaceholder?: string;
  valuePlaceholder?: string;
  addButtonText?: string;
  maxItems?: number;
  minItems?: number;
  /** Property names on each row. Match them to what the server expects. */
  keyField?: string;
  valueField?: string;
  wrapperClassName?: string;
};

/**
 * Form-bound key/value editor for metadata, settings, or attribute bags.
 *
 * Built on `XFormRepeater` rather than written fresh, so it inherits row
 * identity, add/remove limits and the array error slot. The stored shape is an
 * array of `{ key, value }` objects, not a keyed object: an object cannot hold
 * a half-typed or duplicate key while the user is editing, which would make
 * rows vanish mid-keystroke.
 */
export function XFormKeyValue({
  name,
  label,
  keyLabel = "Key",
  valueLabel = "Value",
  keyPlaceholder,
  valuePlaceholder,
  addButtonText = "Add row",
  maxItems,
  minItems,
  keyField = "key",
  valueField = "value",
  wrapperClassName,
}: XFormKeyValueProps) {
  return (
    <XFormRepeater
      addButtonText={addButtonText}
      defaultItem={{ [keyField]: "", [valueField]: "" }}
      label={label}
      maxItems={maxItems}
      minItems={minItems}
      name={name}
      wrapperClassName={wrapperClassName}
    >
      {(index) => (
        <>
          <XFormInput
            label={keyLabel}
            name={`${name}.${index}.${keyField}`}
            placeholder={keyPlaceholder}
          />
          <XFormInput
            label={valueLabel}
            name={`${name}.${index}.${valueField}`}
            placeholder={valuePlaceholder}
          />
        </>
      )}
    </XFormRepeater>
  );
}
