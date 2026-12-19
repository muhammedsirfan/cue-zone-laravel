import { type ReactNode, useContext, useState } from "react";
import { vi } from "vitest";
import type { XFormApi } from "../use-x-form";
import { XFormContext } from "../use-x-form";
import { inertFormApi } from "./form-api-shape";

/**
 * Renders the form's current data as JSON, so a test can assert on exactly what
 * would be submitted rather than on what the control displays.
 */
export function FormDataProbe() {
  const form = useContext(XFormContext);

  return (
    <output data-testid="form-data">{JSON.stringify(form?.data ?? {})}</output>
  );
}

/**
 * Writes values into the form after mount, the way `XFormSheet`'s seeding
 * effect does when a row is opened. Lets a test reproduce "the record arrived
 * later", which a fresh render with different `initialData` cannot.
 */
export function SeedButton({ values }: { values: Record<string, unknown> }) {
  const form = useContext(XFormContext);

  return (
    <button onClick={() => form?.setData(values)} type="button">
      Seed
    </button>
  );
}

/**
 * Provides a working `XFormContext` backed by real React state, so field
 * components re-render on `setData` exactly as they do inside `<XForm>`.
 * Mirrors the Precognition API surface the `x/form` layer touches.
 */
export function TestForm({
  initialData = {},
  errors = {},
  validate = vi.fn(),
  forgetError = vi.fn(),
  children,
}: {
  initialData?: Record<string, unknown>;
  errors?: Record<string, string>;
  /** Spy on the Precognition calls a field makes. */
  validate?: (name: string) => void;
  /** Spy on error clearing, e.g. by `XFormConditional`. */
  forgetError?: (name: string) => void;
  children: ReactNode;
}) {
  const [data, setData] = useState<Record<string, unknown>>(initialData);

  const form = {
    ...inertFormApi(),
    clearErrors: vi.fn(),
    data,
    errors,
    forgetError,
    hasErrors: Object.keys(errors).length > 0,
    reset: vi.fn(),
    resetAndClearErrors: vi.fn(),
    setData,
    setDefaults: vi.fn(),
    validate,
  };

  return (
    <XFormContext.Provider value={form as unknown as XFormApi}>
      {children}
    </XFormContext.Provider>
  );
}
