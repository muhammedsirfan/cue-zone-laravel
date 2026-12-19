import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { XFormPassword } from "../components/x-form-password";
import { FormDataProbe, TestForm } from "./test-harness";

function renderPassword(generate = true) {
  render(
    <TestForm initialData={{ password: "" }}>
      <XFormPassword generate={generate} label="Password" name="password" />
      <FormDataProbe />
    </TestForm>
  );
}

describe("XFormPassword", () => {
  it("fills the field and the form value when Generate is pressed", () => {
    renderPassword();

    fireEvent.click(screen.getByRole("button", { name: "Generate" }));

    const { password } = JSON.parse(
      screen.getByTestId("form-data").textContent ?? "{}"
    );

    expect(password).toHaveLength(16);
    expect(screen.getByLabelText("Password")).toHaveValue(password);
    expect(screen.getByLabelText("Password")).toHaveAttribute("type", "text");
    expect(screen.getByText("Password generated")).toHaveAttribute(
      "aria-live",
      "polite"
    );
  });

  it("has no Generate button unless asked for one", () => {
    renderPassword(false);

    expect(
      screen.queryByRole("button", { name: "Generate" })
    ).not.toBeInTheDocument();
  });
});
