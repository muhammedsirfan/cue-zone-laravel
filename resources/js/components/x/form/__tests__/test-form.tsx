import { vi } from "vitest";
import { inertFormApi } from "./form-api-shape";

export type FormMock = ReturnType<typeof createFormMock>;

/**
 * A stand-in for Inertia's Precognition form. Mirrors the parts of the real API
 * the `x/form` layer touches, with `data`/`errors` mutable so a test can drive
 * a rerender the way React state would.
 */
export function createFormMock(initialData: Record<string, unknown> = {}) {
  const form = {
    ...inertFormApi(),
    clearErrors: vi.fn(() => {
      form.errors = {};
    }),
    data: initialData,
    defaults: initialData,
    errors: {} as Record<string, string>,
    forgetError: vi.fn(),
    hasErrors: false,
    reset: vi.fn(() => {
      form.data = form.defaults;
    }),
    resetAndClearErrors: vi.fn(() => {
      form.reset();
      form.clearErrors();
    }),
    setData: vi.fn(
      (
        updater:
          | Record<string, unknown>
          | ((data: Record<string, unknown>) => Record<string, unknown>)
      ) => {
        form.data =
          typeof updater === "function" ? updater(form.data) : updater;
      }
    ),
    setDefaults: vi.fn((next: Record<string, unknown>) => {
      form.defaults = next;
    }),
    validate: vi.fn(),
  };

  return form;
}
