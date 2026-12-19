import { useMemo, useRef } from "react";
import { useXForm } from "./use-x-form";

const ARRAY_INDEX_REGEX = /^\d+$/u;

/** Read a value from form data by a dot/array path, e.g. `bottles.0.name`. */
export function getByPath(source: unknown, path: string): unknown {
  let cursor: unknown = source;

  for (const key of path.split(".")) {
    if (!cursor || typeof cursor !== "object") {
      return;
    }

    cursor = (cursor as Record<string, unknown>)[key];
  }

  return cursor;
}

/** Immutably set a value on `source` at a dot/array path, cloning along the way. */
export function setByPath<T>(source: T, path: string, value: unknown): T {
  const keys = path.split(".");
  // biome-ignore lint/suspicious/noExplicitAny: generic nested clone
  const clone: any = Array.isArray(source) ? [...source] : { ...source };

  let cursor = clone;
  for (let index = 0; index < keys.length - 1; index += 1) {
    const key = keys[index];
    const nextIsIndex = ARRAY_INDEX_REGEX.test(keys[index + 1]);
    const existing = cursor[key];

    if (Array.isArray(existing)) {
      cursor[key] = [...existing];
    } else if (existing && typeof existing === "object") {
      cursor[key] = { ...existing };
    } else {
      cursor[key] = nextIsIndex ? [] : {};
    }
    cursor = cursor[key];
  }

  cursor[keys.at(-1) as string] = value;
  return clone;
}

export type XFieldApi<V> = {
  name: string;
  value: V;
  error?: string;
  processing: boolean;
  /** True while any Precognition request is in flight. */
  validating: boolean;
  /** Precognition has validated this field and it passed. */
  isValid: boolean;
  /** Precognition has validated this field and it failed. */
  isInvalid: boolean;
  /** The user has interacted with this field. */
  isTouched: boolean;
  setValue: (next: V) => void;
  /** Write the value and immediately ask the server to validate it. */
  setValueAndValidate: (next: V) => void;
  validate: () => void;
  /** Mark as interacted without triggering a request (e.g. on focus). */
  touch: () => void;
  /** Drop this field's error, e.g. when the field is conditionally hidden. */
  clearError: () => void;
};

/**
 * Binds a single (possibly nested) field to the Inertia form. Supports dot/array
 * paths like `bottles.0.name`, so field wrappers work at the top level and
 * inside `XFormRepeater`. Exposes the full Precognition state for the field.
 */
export function useXField<V = unknown>(name: string): XFieldApi<V> {
  const form = useXForm();

  // Inertia recreates the form object every render, so reading it through a ref
  // is what lets the callbacks below keep one identity for the field's lifetime.
  const formRef = useRef(form);
  formRef.current = form;

  // Stable for as long as `name` is. Field wrappers pass these straight down as
  // props, so a fresh identity per render would defeat `React.memo` on the
  // controls that are expensive to re-render (the dropdown, the editor, the
  // uploader) — every keystroke in any field re-renders every other field.
  const callbacks = useMemo(() => {
    const setValue = (next: V) => {
      // biome-ignore lint/suspicious/noExplicitAny: function-updater form of setData
      (formRef.current.setData as (updater: (data: any) => any) => void)(
        (data) => setByPath(data, name, next)
      );
    };

    const validate = () => {
      formRef.current.validate(name);
    };

    return {
      clearError: () => formRef.current.forgetError(name),
      setValue,
      setValueAndValidate: (next: V) => {
        setValue(next);
        validate();
      },
      touch: () => formRef.current.touch(name),
      validate,
    };
  }, [name]);

  return {
    ...callbacks,
    error: form.errors[name],
    isInvalid: form.invalid(name),
    isTouched: form.touched(name),
    isValid: form.valid(name),
    name,
    processing: form.processing,
    validating: form.validating,
    value: getByPath(form.data, name) as V,
  };
}
