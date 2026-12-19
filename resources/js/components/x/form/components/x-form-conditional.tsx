import { type ReactNode, useEffect, useRef } from "react";
import { useXForm } from "../use-x-form";

type XFormConditionalProps = {
  /** Receives the whole form payload; return true to render the children. */
  // biome-ignore lint/suspicious/noExplicitAny: form data shape is per-form/dynamic
  when: (data: Record<string, any>) => boolean;
  /**
   * Field names inside this block. While hidden, their server errors are
   * cleared — otherwise a field the user can no longer see keeps a validation
   * message, and the form reports errors with nothing to fix on screen.
   */
  clear?: string[];
  /** Render the children hidden instead of unmounting them. */
  keepMounted?: boolean;
  children: ReactNode;
};

/**
 * Shows a block of fields only when the form's data satisfies `when`.
 *
 * Unmounts by default. Note the payload keeps whatever the hidden fields last
 * held: `XForm` submits `data`, not the DOM, so clearing values is the server's
 * business (or pass a `transform`). What is handled here is errors, since a
 * message attached to an invisible field is unfixable.
 */
export function XFormConditional({
  when,
  clear,
  keepMounted = false,
  children,
}: XFormConditionalProps) {
  const form = useXForm();
  const visible = when(form.data);

  const clearRef = useRef(clear);
  clearRef.current = clear;
  const formRef = useRef(form);
  formRef.current = form;

  useEffect(() => {
    if (visible) {
      return;
    }
    for (const name of clearRef.current ?? []) {
      formRef.current.forgetError(name);
      // Repeater rows carry dotted keys (`options.0.name`) that would keep
      // their messages even though no visible field can fix them.
      for (const key of Object.keys(formRef.current.errors)) {
        if (key.startsWith(`${name}.`)) {
          formRef.current.forgetError(key);
        }
      }
    }
  }, [visible]);

  if (!visible) {
    return keepMounted ? <div hidden>{children}</div> : null;
  }

  return <>{children}</>;
}
