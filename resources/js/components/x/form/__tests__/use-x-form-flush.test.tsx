import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { createFormMock } from "./test-form";

const calls: string[] = [];

const formMock = createFormMock();
formMock.submit = vi.fn(() => {
  calls.push("submit");
});

vi.mock("@inertiajs/react", () => ({
  router: { on: () => () => undefined },
  useForm: () => formMock,
  usePage: () => ({ props: {} }),
}));

const { XForm } = await import("@/components/x/form/x-form");
const { useRegisterXFormFlush } = await import(
  "@/components/x/form/use-x-form-flush"
);

/** Stands in for a field that defers its writes, e.g. the rich-text editor. */
function DeferredField({ label }: { label: string }) {
  useRegisterXFormFlush(() => {
    calls.push(label);
  });

  return <p>{label}</p>;
}

const SUBMIT_LABEL = /save/iu;

beforeEach(() => {
  calls.length = 0;
  vi.clearAllMocks();
});

describe("XForm flush registry", () => {
  it("flushes every registered field before submitting", async () => {
    const user = userEvent.setup();
    render(
      <XForm action="/things" defaultValues={{}} submitLabel="Save">
        <DeferredField label="editor-a" />
        <DeferredField label="editor-b" />
      </XForm>
    );

    await user.click(screen.getByRole("button", { name: SUBMIT_LABEL }));

    // Both fields commit, and both commit before the payload is read.
    expect(calls).toEqual(["editor-a", "editor-b", "submit"]);
  });

  it("stops flushing a field once it unmounts", async () => {
    const user = userEvent.setup();
    const { rerender } = render(
      <XForm action="/things" defaultValues={{}} submitLabel="Save">
        <DeferredField label="editor-a" />
      </XForm>
    );

    rerender(
      <XForm action="/things" defaultValues={{}} submitLabel="Save">
        <span>gone</span>
      </XForm>
    );

    await user.click(screen.getByRole("button", { name: SUBMIT_LABEL }));

    expect(calls).toEqual(["submit"]);
  });

  it("is a no-op for a field rendered outside a form", () => {
    // Registering without a provider must not throw — fields stay standalone.
    expect(() => render(<DeferredField label="loose" />)).not.toThrow();
    expect(calls).toEqual([]);
  });
});
