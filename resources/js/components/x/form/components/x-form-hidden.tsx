import { useEffect } from "react";
import { useXField } from "../use-x-field";

type XFormHiddenProps = {
  name: string;
  /**
   * When given, the field is kept in sync with this value. Use for values the
   * user never edits but the server needs (a parent id, a tenant, a mode).
   */
  value?: unknown;
};

/**
 * A field that carries a value in the payload without rendering a control.
 * Renders nothing, so it never disturbs the form's grid.
 */
export function XFormHidden({ name, value }: XFormHiddenProps) {
  const field = useXField<unknown>(name);
  const { setValue, value: current } = field;

  // Compared by serialised value, so an inline object/array literal does not
  // read as "changed" on every render and loop.
  const serialised = JSON.stringify(value ?? null);
  const currentSerialised = JSON.stringify(current ?? null);

  // biome-ignore lint/correctness/useExhaustiveDependencies: compare by value, not by the identities behind it
  useEffect(() => {
    if (value !== undefined && serialised !== currentSerialised) {
      setValue(value);
    }
  }, [serialised, currentSerialised]);

  return null;
}
