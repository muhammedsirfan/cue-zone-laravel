import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import type { AsyncLoaderParams, AsyncLoadResult } from "../use-async-options";
import {
  type DropdownOption,
  type DropdownValue,
  XDropdown,
} from "../x-dropdown";

const OPTIONS: DropdownOption[] = [
  { label: "Returnable", value: "returnable" },
  { label: "Disposable", value: "disposable" },
];

function openList() {
  return userEvent.click(screen.getByRole("combobox"));
}

describe("XDropdown static filtering", () => {
  it("narrows the list to case-insensitive matches as the user types", async () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "RETURN");

    await waitFor(() =>
      expect(screen.queryByText("Disposable")).not.toBeInTheDocument()
    );
    expect(screen.getByText("Returnable")).toBeInTheDocument();
  });

  it("reports no results rather than an empty list when nothing matches", async () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "zzz");

    expect(await screen.findByText("No results found.")).toBeInTheDocument();
  });
});

describe("XDropdown single select", () => {
  it("emits the chosen value and closes the list", async () => {
    const onChange = vi.fn();
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={onChange}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();
    await userEvent.click(screen.getByText("Returnable"));

    expect(onChange).toHaveBeenCalledWith("returnable");
    await waitFor(() =>
      expect(screen.queryByPlaceholderText("Search…")).not.toBeInTheDocument()
    );
  });

  it("deselects when the already-selected row is chosen again", async () => {
    const onChange = vi.fn();
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={onChange}
        options={OPTIONS}
        value="returnable"
      />
    );

    await openList();
    await userEvent.click(screen.getByRole("option", { name: /Returnable/u }));

    expect(onChange).toHaveBeenCalledWith(null);
  });

  it("starts the next search from scratch after a selection", async () => {
    function Host() {
      const [value, setValue] = useState<DropdownValue | null>(null);

      return (
        <XDropdown
          id="type"
          label="Type"
          onChange={setValue}
          options={OPTIONS}
          value={value}
        />
      );
    }

    render(<Host />);

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "Return");
    await userEvent.click(screen.getByRole("option", { name: /Returnable/u }));

    await openList();

    expect(screen.getByPlaceholderText("Search…")).toHaveValue("");
    expect(screen.getByText("Disposable")).toBeInTheDocument();
  });
});

describe("XDropdown clear button", () => {
  it("clears the selection without opening the list", async () => {
    const onChange = vi.fn();
    render(
      <XDropdown
        clearable
        id="type"
        label="Type"
        onChange={onChange}
        options={OPTIONS}
        value="returnable"
      />
    );

    await userEvent.click(
      screen.getByRole("button", { name: "Clear selection" })
    );

    expect(onChange).toHaveBeenCalledWith(null);
    expect(screen.queryByPlaceholderText("Search…")).not.toBeInTheDocument();
  });

  it("offers no clear button when there is no selection", () => {
    render(
      <XDropdown
        clearable
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        value={null}
      />
    );

    expect(
      screen.queryByRole("button", { name: "Clear selection" })
    ).not.toBeInTheDocument();
  });

  it("offers no clear button when the control is disabled", () => {
    render(
      <XDropdown
        clearable
        disabled
        id="type"
        label="Type"
        onChange={() => undefined}
        options={OPTIONS}
        value="returnable"
      />
    );

    expect(
      screen.queryByRole("button", { name: "Clear selection" })
    ).not.toBeInTheDocument();
  });

  it("is not offered on a multi select, where badges do the removing", () => {
    render(
      <XDropdown
        clearable
        id="type"
        label="Type"
        multiple
        onChange={() => undefined}
        options={OPTIONS}
        value={["returnable"]}
      />
    );

    expect(
      screen.queryByRole("button", { name: "Clear selection" })
    ).not.toBeInTheDocument();
  });
});

describe("XDropdown multi select", () => {
  it("accumulates values and keeps the list open for the next pick", async () => {
    const onChange = vi.fn();
    render(
      <XDropdown
        id="type"
        label="Type"
        multiple
        onChange={onChange}
        options={OPTIONS}
        value={["returnable"]}
      />
    );

    await openList();
    await userEvent.click(screen.getByRole("option", { name: /Disposable/u }));

    expect(onChange).toHaveBeenCalledWith(["returnable", "disposable"]);
    expect(screen.getByPlaceholderText("Search…")).toBeInTheDocument();
  });

  it("carries the field label as its accessible name", () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        multiple
        onChange={() => undefined}
        options={OPTIONS}
        value={["returnable"]}
      />
    );

    expect(screen.getByRole("combobox")).toHaveAccessibleName("Type");
  });

  it("removes a value when its selected row is chosen again", async () => {
    const onChange = vi.fn();
    render(
      <XDropdown
        id="type"
        label="Type"
        multiple
        onChange={onChange}
        options={OPTIONS}
        value={["returnable", "disposable"]}
      />
    );

    await openList();
    await userEvent.click(screen.getByRole("option", { name: /Returnable/u }));

    expect(onChange).toHaveBeenCalledWith(["disposable"]);
  });
});

describe("XDropdown async search", () => {
  it("issues one request for a burst of typing, for the final term", async () => {
    const onLoad = vi.fn(({ query }: AsyncLoaderParams) =>
      Promise.resolve<AsyncLoadResult<DropdownOption>>({
        options: [
          { label: `for-${query || "empty"}`, value: query || "empty" },
        ],
      })
    );

    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        onLoad={onLoad}
        value={null}
      />
    );

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "abc");

    await screen.findByText("for-abc", undefined, { timeout: 3000 });
    expect(onLoad.mock.calls.map(([params]) => params.query)).toEqual([
      "",
      "abc",
    ]);
  });

  it("replaces a failure message with the spinner while the retry runs", async () => {
    let attempt = 0;
    const onLoad = vi.fn(() => {
      attempt += 1;
      if (attempt === 1) {
        return Promise.reject(new Error("Service unavailable"));
      }
      return new Promise<AsyncLoadResult<DropdownOption>>((resolve) => {
        setTimeout(
          () => resolve({ options: [{ label: "Alpha", value: "a" }] }),
          150
        );
      });
    });

    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        onLoad={onLoad}
        value={null}
      />
    );

    await openList();
    await screen.findByRole("alert");

    await userEvent.click(screen.getByRole("button", { name: "Retry" }));

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
    expect(screen.getByText("Loading…")).toBeInTheDocument();
    expect(await screen.findByText("Alpha")).toBeInTheDocument();
  });
});

describe("XDropdown create row", () => {
  it("waits for an async onCreate and refuses a second click meanwhile", async () => {
    let release: (option: DropdownOption) => void = () => undefined;
    const onCreate = vi.fn(
      () =>
        new Promise<DropdownOption>((resolve) => {
          release = resolve;
        })
    );
    const onChange = vi.fn();

    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={onChange}
        onCreate={onCreate}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "Fresh");

    const createRow = await screen.findByText('Add "Fresh"');
    await userEvent.click(createRow);
    await userEvent.click(createRow);

    expect(onCreate).toHaveBeenCalledTimes(1);

    await waitFor(() => release({ label: "Fresh", value: "fresh" }));

    await waitFor(() => expect(onChange).toHaveBeenCalledWith("fresh"));
  });

  it("trims the typed text before offering to create it", async () => {
    const onCreate = vi.fn((label: string) => ({ label, value: label }));

    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        onCreate={onCreate}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "  Fresh  ");

    await userEvent.click(await screen.findByText('Add "Fresh"'));

    expect(onCreate).toHaveBeenCalledWith("Fresh");
  });

  it("offers nothing to create from a blank search box", async () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        onCreate={(label) => ({ label, value: label })}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();

    expect(screen.queryByText(/^Add "/u)).not.toBeInTheDocument();
  });

  it("matches an existing label case-insensitively before offering to create", async () => {
    render(
      <XDropdown
        id="type"
        label="Type"
        onChange={() => undefined}
        onCreate={(label) => ({ label, value: label })}
        options={OPTIONS}
        value={null}
      />
    );

    await openList();
    await userEvent.type(screen.getByPlaceholderText("Search…"), "returnable");

    expect(screen.queryByText(/^Add "/u)).not.toBeInTheDocument();
  });
});
