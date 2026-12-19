import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { ReactNode } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock({ name: "" });

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  Link: ({ href, children }: { href: string; children: ReactNode }) => (
    <a href={href}>{children}</a>
  ),
  router: { on: () => () => undefined },
  useForm: () => formMock,
  usePage: () => ({ props: { auth: { panel: "admin" } }, url: "/x" }),
}));

const { XForm } = await import("../x-form");

type SubmitOptions = {
  onError?: (errors: Record<string, string>) => void;
  onSuccess?: () => void;
};

function renderForm() {
  return render(
    <XForm action="/products" defaultValues={{ name: "" }}>
      <p>fields</p>
    </XForm>
  );
}

async function submitForm() {
  const user = userEvent.setup();
  await user.click(screen.getByRole("button", { name: "Submit" }));
}

beforeEach(() => {
  vi.clearAllMocks();
  formMock.errors = {};
  formMock.isDirty = false;
  formMock.processing = false;
  formMock.submit.mockImplementation((options: SubmitOptions) => {
    options.onError?.(formMock.errors);
  });
});

describe("XForm error summary", () => {
  it("shows nothing for errors that arrive without a submit", () => {
    formMock.errors = { a: "x", b: "y" };

    const { container } = renderForm();

    expect(container.querySelector('[role="alert"]')).toBeNull();
  });

  it("summarises every error after a failed submit", async () => {
    formMock.errors = { a: "x", b: "y" };

    renderForm();
    await submitForm();

    expect(screen.getByText(/2 problems/iu)).toBeInTheDocument();
  });

  it("stays hidden after a failed submit with a single error", async () => {
    formMock.errors = { a: "x" };

    renderForm();
    await submitForm();

    expect(document.querySelector('[role="alert"]')).toBeNull();
  });

  it("drops the summary once a submit succeeds", async () => {
    formMock.errors = { a: "x", b: "y" };

    renderForm();
    await submitForm();
    expect(screen.getByText(/2 problems/iu)).toBeInTheDocument();

    formMock.errors = {};
    formMock.submit.mockImplementation((options: SubmitOptions) => {
      options.onSuccess?.();
    });
    await submitForm();

    expect(screen.queryByText(/2 problems/iu)).not.toBeInTheDocument();
  });

  it("drops the summary once live validation clears every error", async () => {
    formMock.errors = { a: "x", b: "y" };

    const { rerender } = renderForm();
    await submitForm();
    expect(screen.getByText(/2 problems/iu)).toBeInTheDocument();

    formMock.errors = {};
    rerender(
      <XForm action="/products" defaultValues={{ name: "" }}>
        <p>fields</p>
      </XForm>
    );

    formMock.errors = { a: "x", b: "y" };
    rerender(
      <XForm action="/products" defaultValues={{ name: "" }}>
        <p>fields</p>
      </XForm>
    );

    expect(screen.queryByText(/2 problems/iu)).not.toBeInTheDocument();
  });

  it("counts only errors that carry a message", async () => {
    formMock.errors = { a: "x", b: "" };

    renderForm();
    await submitForm();

    expect(document.querySelector('[role="alert"]')).toBeNull();
  });
});
