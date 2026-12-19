import { vi } from "vitest";

/**
 * The inert half of Inertia's Precognition form API — everything the `x/form`
 * layer reads or calls but that no test drives.
 *
 * Both harnesses in this directory need the whole surface present or the fields
 * throw, while differing only in how they hold `data`, `errors` and `setData`:
 * `createFormMock` mutates a plain object, `TestForm` uses real React state.
 * Keeping the shared remainder here stops the two drifting apart, which they
 * had already started to do.
 */
export function inertFormApi() {
  return {
    invalid: () => false,
    isDirty: false,
    processing: false,
    progress: null,
    recentlySuccessful: false,
    setValidationTimeout: vi.fn(),
    submit: vi.fn(),
    touch: vi.fn(),
    touched: () => false,
    transform: vi.fn(),
    valid: () => false,
    validating: false,
    wasSuccessful: false,
  };
}
