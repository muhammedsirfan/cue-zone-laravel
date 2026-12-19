import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { XDropdown } from "../x-dropdown";

const OPTIONS = [
  { label: "Returnable", value: "Returnable" },
  { label: "Disposable", value: "Disposable" },
];

describe("XDropdown trigger", () => {
  /**
   * Form defaults are commonly `field: ""` (see the product and user forms),
   * which used to count as a selection and rendered an empty trigger instead
   * of the placeholder.
   */
  it.each([
    ["an empty string", ""],
    ["null", null],
    ["undefined", undefined],
  ])("shows the placeholder when the value is %s", (_name, value) => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        placeholder="Select a type"
        value={value as string | null}
      />
    );

    expect(screen.getByText("Select a type")).toBeInTheDocument();
  });

  it("shows the selected label once a value is set", () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        placeholder="Select a type"
        value="Returnable"
      />
    );

    expect(screen.getByText("Returnable")).toBeInTheDocument();
    expect(screen.queryByText("Select a type")).not.toBeInTheDocument();
  });

  it("still renders a value whose label has not loaded yet", () => {
    // Async `url`/`onLoad` dropdowns open with an empty option cache; an edit
    // must show the raw value rather than falling back to the placeholder.
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        options={[]}
        placeholder="Select a type"
        value="Returnable"
      />
    );

    expect(screen.getByText("Returnable")).toBeInTheDocument();
  });
});

describe("XDropdown multi-select trigger", () => {
  function renderMultiple(onChange = vi.fn()) {
    render(
      <XDropdown
        id="type"
        label="Type"
        multiple
        onChange={onChange}
        options={OPTIONS}
        placeholder="Select a type"
        value={["Returnable", "Disposable"]}
      />
    );

    return onChange;
  }

  it("does not nest the badge remove buttons inside the trigger button", () => {
    const { container } = render(
      <XDropdown
        id="type"
        label="Type"
        multiple
        onChange={() => undefined}
        options={OPTIONS}
        placeholder="Select a type"
        value={["Returnable"]}
      />
    );

    // A <button> inside a <button> is invalid HTML: the parser unnests it, so
    // the SSR markup and the client tree disagree and hydration fails.
    expect(container.querySelectorAll("button button")).toHaveLength(0);
  });

  it("keeps the trigger operable by keyboard", async () => {
    const user = userEvent.setup();
    renderMultiple();

    const trigger = screen.getByRole("combobox");
    expect(trigger).toHaveAttribute("tabindex", "0");

    trigger.focus();
    await user.keyboard("{Enter}");

    expect(trigger).toHaveAttribute("aria-expanded", "true");
  });

  it("removes just that value when a badge is dismissed", async () => {
    const user = userEvent.setup();
    const onChange = renderMultiple();

    const [remove] = screen.getAllByRole("button", { name: /remove/iu });
    await user.click(remove);

    expect(onChange).toHaveBeenCalledWith(["Disposable"]);
  });

  it("starts the single trigger at the default control height", () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        value="Returnable"
      />
    );

    const { className } = screen.getByRole("combobox");
    expect(className).toContain("h-8");
    expect(className).not.toContain("h-7");
  });

  it("starts the multiple trigger at the default control height", () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        multiple
        onChange={() => undefined}
        options={OPTIONS}
        value={[]}
      />
    );

    const { className } = screen.getByRole("combobox");
    expect(className).toContain("min-h-8");
    expect(className).not.toContain("min-h-7");
  });
});
