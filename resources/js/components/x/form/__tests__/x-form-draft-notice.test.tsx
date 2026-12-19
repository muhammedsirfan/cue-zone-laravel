import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock({ name: "", type: "" });
const discardDraft = vi.fn();

vi.mock("@/lib/drafts", () => ({
  discardDraft: (...args: unknown[]) => discardDraft(...args),
  saveDraft: vi.fn(),
}));

vi.mock("../use-x-form", () => ({
  useXForm: () => formMock,
}));

const { XFormDraftNotice } = await import("../components/x-form-draft-notice");

const draft = {
  payload: { name: "Water" },
  saved_at: "2026-10-03T10:00:00+00:00",
};

beforeEach(() => {
  vi.clearAllMocks();
  discardDraft.mockResolvedValue(true);
  formMock.data = { name: "", type: "Disposable" };
  formMock.isDirty = false;
});

describe("XFormDraftNotice", () => {
  it("renders nothing without a draft", () => {
    const { container } = render(
      <XFormDraftNotice draft={null} formKey="products.create" noun="product" />
    );

    expect(container).toBeEmptyDOMElement();
  });

  it("merges the draft into the form and hides on Continue", async () => {
    render(
      <XFormDraftNotice
        draft={draft}
        formKey="products.create"
        noun="product"
      />
    );
    expect(screen.getByText(/unfinished product/u)).toBeInTheDocument();

    await userEvent.click(screen.getByRole("button", { name: "Continue" }));

    expect(formMock.setData).toHaveBeenCalledWith({
      name: "Water",
      type: "Disposable",
    });
    expect(screen.queryByText(/unfinished product/u)).not.toBeInTheDocument();
  });

  it("deletes the draft and hides on Discard", async () => {
    render(
      <XFormDraftNotice
        draft={draft}
        formKey="products.create"
        noun="product"
      />
    );

    await userEvent.click(
      screen.getByRole("button", { name: "Discard draft" })
    );

    expect(discardDraft).toHaveBeenCalledWith("products.create");
    expect(screen.queryByText(/unfinished product/u)).not.toBeInTheDocument();
  });

  it("keeps the notice when discarding fails", async () => {
    discardDraft.mockResolvedValue(false);
    render(
      <XFormDraftNotice
        draft={draft}
        formKey="products.create"
        noun="product"
      />
    );

    await userEvent.click(
      screen.getByRole("button", { name: "Discard draft" })
    );

    expect(screen.getByText(/unfinished product/u)).toBeInTheDocument();
  });

  it("hides once the user starts typing instead", () => {
    const notice = () => (
      <XFormDraftNotice
        draft={draft}
        formKey="products.create"
        noun="product"
      />
    );
    const { rerender } = render(notice());

    formMock.isDirty = true;
    rerender(notice());
    formMock.isDirty = false;
    rerender(notice());

    expect(screen.queryByText(/unfinished product/u)).not.toBeInTheDocument();
    expect(discardDraft).not.toHaveBeenCalled();
  });

  it("discards the draft when Reset follows Continue", async () => {
    const notice = () => (
      <XFormDraftNotice
        draft={draft}
        formKey="products.create"
        noun="product"
      />
    );
    const { rerender } = render(notice());

    await userEvent.click(screen.getByRole("button", { name: "Continue" }));
    formMock.isDirty = true;
    rerender(notice());
    expect(discardDraft).not.toHaveBeenCalled();

    formMock.isDirty = false;
    rerender(notice());

    expect(discardDraft).toHaveBeenCalledExactlyOnceWith("products.create");
  });
});
