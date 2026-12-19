import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { XFormCheckboxGroup } from "../components/x-form-checkbox-group";
import { XFormDropdown } from "../components/x-form-dropdown";
import { XFormErrorSummary } from "../components/x-form-error-summary";
import { XFormInput } from "../components/x-form-input";
import { FormDataProbe, TestForm } from "./test-harness";

const PLANS = [
  { label: "Email", value: "email" },
  { label: "SMS", value: "sms" },
  { label: "Push", value: "push" },
];

describe("XFormCheckboxGroup", () => {
  it("adds and removes values from the bound array", async () => {
    const user = userEvent.setup();
    const validate = vi.fn();

    render(
      <TestForm initialData={{ channels: ["email"] }} validate={validate}>
        <XFormCheckboxGroup label="Channels" name="channels" options={PLANS} />
        <FormDataProbe />
      </TestForm>
    );

    expect(screen.getByRole("checkbox", { name: "Email" })).toBeChecked();

    await user.click(screen.getByRole("checkbox", { name: "Push" }));
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"channels":["email","push"]}'
    );

    await user.click(screen.getByRole("checkbox", { name: "Email" }));
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"channels":["push"]}'
    );
    expect(validate).toHaveBeenCalledWith("channels");
  });

  it("names the whole group, not just each box", () => {
    render(
      <TestForm initialData={{ channels: [] }}>
        <XFormCheckboxGroup label="Channels" name="channels" options={PLANS} />
      </TestForm>
    );

    expect(screen.getByRole("group", { name: "Channels" })).toBeInTheDocument();
  });
});

describe("XFormErrorSummary", () => {
  it("renders nothing while the form is valid", () => {
    const { container } = render(
      <TestForm initialData={{ name: "" }}>
        <XFormErrorSummary />
      </TestForm>
    );

    expect(container.querySelector('[role="alert"]')).toBeNull();
  });

  it("lists each error and links it to its field", () => {
    render(
      <TestForm
        errors={{ "bottles.0.name": "Name is required", email: "Invalid" }}
        initialData={{ email: "" }}
      >
        <XFormErrorSummary />
        <XFormInput label="Email" name="email" />
      </TestForm>
    );

    // Scoped by heading: the field's own error node is also role="alert".
    const alert = screen
      .getByText(/problems need your attention/u)
      .closest('[role="alert"]');
    expect(alert).toHaveTextContent("2 problems need your attention");
    // The raw path is humanised, and array indices read one-based.
    expect(alert).toHaveTextContent("Bottles 1 name");
    expect(screen.getByRole("link", { name: "Email" })).toHaveAttribute(
      "href",
      "#email"
    );
  });

  it("prefers a supplied label over the humanised path", () => {
    render(
      <TestForm errors={{ "bottles.0.name": "Required" }} initialData={{}}>
        <XFormErrorSummary labels={{ "bottles.0.name": "First bottle" }} />
      </TestForm>
    );

    expect(
      screen.getByRole("link", { name: "First bottle" })
    ).toBeInTheDocument();
  });
});

describe("XFormDropdown creatable", () => {
  it("offers a create row for an unmatched query and selects the result", async () => {
    const user = userEvent.setup();
    const onCreate = vi.fn((label: string) => ({
      label,
      value: `new-${label}`,
    }));

    render(
      <TestForm initialData={{ tag: null }}>
        <XFormDropdown
          label="Tag"
          name="tag"
          onCreate={onCreate}
          options={[{ label: "Existing", value: "existing" }]}
        />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(screen.getByLabelText("Tag"));
    await user.type(screen.getByPlaceholderText("Search…"), "Fresh");

    await user.click(screen.getByText('Add "Fresh"'));

    expect(onCreate).toHaveBeenCalledWith("Fresh");
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"tag":"new-Fresh"}'
    );
  });

  it("does not offer to create something that already exists", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ tag: null }}>
        <XFormDropdown
          label="Tag"
          name="tag"
          onCreate={(label) => ({ label, value: label })}
          options={[{ label: "Existing", value: "existing" }]}
        />
      </TestForm>
    );

    await user.click(screen.getByLabelText("Tag"));
    await user.type(screen.getByPlaceholderText("Search…"), "Existing");

    expect(screen.queryByText('Add "Existing"')).not.toBeInTheDocument();
  });
});
