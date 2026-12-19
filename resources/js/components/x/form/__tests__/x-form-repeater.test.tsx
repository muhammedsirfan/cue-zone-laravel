import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { type FormEvent, useRef } from "react";
import { describe, expect, it, vi } from "vitest";
import { XFormInput } from "../components/x-form-input";
import { XFormRepeater } from "../components/x-form-repeater";
import { XFormTextArea } from "../components/x-form-text-area";
import { FormDataProbe, TestForm } from "./test-harness";

let instanceCounter = 0;

const EMPTY_LINE = { name: "", qty: 0 };

/**
 * Renders the identity of its own React instance. A row that keeps its key
 * keeps this component mounted, so the number is stable; a remount produces a
 * fresh one.
 */
function RowIdentity() {
  const id = useRef<number | null>(null);
  if (id.current === null) {
    instanceCounter += 1;
    id.current = instanceCounter;
  }

  return <span data-testid="row-identity">{id.current}</span>;
}

describe("XFormRepeater", () => {
  it("keeps surviving rows mounted when an earlier row is removed", async () => {
    instanceCounter = 0;
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ bottles: [{ name: "A" }, { name: "B" }] }}>
        <XFormRepeater label="Bottles" name="bottles">
          {() => <RowIdentity />}
        </XFormRepeater>
      </TestForm>
    );

    const before = screen
      .getAllByTestId("row-identity")
      .map((node) => node.textContent);
    expect(before).toEqual(["1", "2"]);

    const [removeFirst] = screen.getAllByRole("button", {
      name: /remove item/iu,
    });
    await user.click(removeFirst);

    // The second row is still the *same* component instance, not a remount of
    // row 0's subtree with row 1's data.
    expect(
      screen.getAllByTestId("row-identity").map((node) => node.textContent)
    ).toEqual(["2"]);
  });

  it("adds an independent object row per click", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ bottles: [] }}>
        <XFormRepeater
          defaultItem={{ name: "" }}
          label="Bottles"
          name="bottles"
        >
          {(index) => (
            <XFormInput
              label={`Name ${index}`}
              name={`bottles.${index}.name`}
            />
          )}
        </XFormRepeater>
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: /add item/iu }));
    await user.click(screen.getByRole("button", { name: /add item/iu }));

    await user.type(screen.getByLabelText("Name 0"), "First");

    // Rows are cloned, so typing in one never leaks into the other.
    expect(screen.getByLabelText("Name 0")).toHaveValue("First");
    expect(screen.getByLabelText("Name 1")).toHaveValue("");
  });

  it("supports scalar rows bound directly at the index", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ tags: [] }}>
        <XFormRepeater defaultItem="" label="Tags" name="tags">
          {(index) => (
            <XFormInput label={`Tag ${index}`} name={`tags.${index}`} />
          )}
        </XFormRepeater>
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: /add item/iu }));
    await user.type(screen.getByLabelText("Tag 0"), "New");

    expect(screen.getByLabelText("Tag 0")).toHaveValue("New");
  });

  it("renders the array-level error", () => {
    render(
      <TestForm
        errors={{ bottles: "At least one bottle is required." }}
        initialData={{ bottles: [] }}
      >
        <XFormRepeater label="Bottles" minItems={1} name="bottles">
          {() => <RowIdentity />}
        </XFormRepeater>
      </TestForm>
    );

    expect(screen.getByRole("alert")).toHaveTextContent(
      "At least one bottle is required."
    );
  });
});

/**
 * Rows with the spreadsheet affordances on, inside a real `<form>` so the
 * submit path the `keyboard` guard exists for is in the tree.
 */
function Lines({
  initial,
  maxItems,
  onSubmit,
  custom = false,
}: {
  initial: object[];
  maxItems?: number;
  onSubmit?: (event: FormEvent) => void;
  custom?: boolean;
}) {
  return (
    <TestForm initialData={{ items: initial }}>
      <form onSubmit={onSubmit}>
        <XFormRepeater
          defaultItem={EMPTY_LINE}
          keyboard
          label="Lines"
          maxItems={maxItems}
          name="items"
          pasteColumns={["name", "qty"]}
        >
          {(index) => (
            <>
              <XFormInput
                label={`Item ${index}`}
                name={`items.${index}.name`}
              />
              <XFormInput label={`Qty ${index}`} name={`items.${index}.qty`} />
              {custom && (
                <input
                  aria-label={`Custom ${index}`}
                  onKeyDown={(event) => event.preventDefault()}
                  onPaste={(event) => event.preventDefault()}
                />
              )}
            </>
          )}
        </XFormRepeater>
      </form>
      <FormDataProbe />
    </TestForm>
  );
}

function Notes() {
  return (
    <TestForm initialData={{ items: [{ note: "" }] }}>
      <XFormRepeater
        defaultItem={{ note: "" }}
        keyboard
        label="Notes"
        name="items"
      >
        {(index) => (
          <XFormTextArea label={`Note ${index}`} name={`items.${index}.note`} />
        )}
      </XFormRepeater>
    </TestForm>
  );
}

function rows(): object[] {
  return JSON.parse(screen.getByTestId("form-data").textContent ?? "{}").items;
}

describe("XFormRepeater keyboard entry", () => {
  it("moves to the next row on Enter without adding one", async () => {
    const user = userEvent.setup();
    render(<Lines initial={[EMPTY_LINE, EMPTY_LINE]} />);

    await user.click(screen.getByLabelText("Item 0"));
    await user.keyboard("{Enter}");

    expect(rows()).toHaveLength(2);
    await waitFor(() => expect(screen.getByLabelText("Item 1")).toHaveFocus());
  });

  it("adds a row on Enter in the last one and focuses it", async () => {
    const user = userEvent.setup();
    render(<Lines initial={[EMPTY_LINE]} />);

    await user.click(screen.getByLabelText("Qty 0"));
    await user.keyboard("{Enter}");

    expect(rows()).toHaveLength(2);
    await waitFor(() => expect(screen.getByLabelText("Item 1")).toHaveFocus());
  });

  it("leaves Shift+Enter alone", async () => {
    const user = userEvent.setup();
    render(<Lines initial={[EMPTY_LINE, EMPTY_LINE]} />);

    const input = screen.getByLabelText("Item 0");
    await user.click(input);

    expect(fireEvent.keyDown(input, { key: "Enter", shiftKey: true })).toBe(
      true
    );
    expect(rows()).toHaveLength(2);
    expect(input).toHaveFocus();
  });

  it("never submits the form from a row field", async () => {
    const onSubmit = vi.fn();
    const user = userEvent.setup();
    render(<Lines initial={[EMPTY_LINE]} onSubmit={onSubmit} />);

    const input = screen.getByLabelText("Item 0");
    await user.click(input);

    expect(fireEvent.keyDown(input, { key: "Enter" })).toBe(false);
    expect(onSubmit).not.toHaveBeenCalled();
  });

  it("leaves an Enter a field already handled", async () => {
    const user = userEvent.setup();
    render(<Lines custom initial={[EMPTY_LINE]} />);

    await user.click(screen.getByLabelText("Custom 0"));
    await user.keyboard("{Enter}");

    expect(rows()).toHaveLength(1);
    expect(screen.getByLabelText("Custom 0")).toHaveFocus();
  });

  it("leaves Enter in a textarea to insert a newline", async () => {
    const user = userEvent.setup();
    render(<Notes />);

    const textarea = screen.getByLabelText("Note 0");
    await user.click(textarea);

    expect(fireEvent.keyDown(textarea, { key: "Enter" })).toBe(true);
    expect(textarea).toHaveFocus();
  });
});

describe("XFormRepeater spreadsheet paste", () => {
  it("turns pasted lines into rows", () => {
    render(<Lines initial={[EMPTY_LINE]} />);

    fireEvent.paste(screen.getByLabelText("Item 0"), {
      clipboardData: { getData: () => "A\t2\nB\t3" },
    });

    expect(rows()).toEqual([
      { name: "A", qty: 2 },
      { name: "B", qty: 3 },
    ]);
  });

  it("stops at maxItems", () => {
    render(<Lines initial={[EMPTY_LINE]} maxItems={1} />);

    fireEvent.paste(screen.getByLabelText("Item 0"), {
      clipboardData: { getData: () => "A\t2\nB\t3" },
    });

    expect(rows()).toEqual([{ name: "A", qty: 2 }]);
  });

  it("reads a currency-formatted cell as a number", () => {
    render(<Lines initial={[EMPTY_LINE]} />);

    fireEvent.paste(screen.getByLabelText("Item 0"), {
      clipboardData: { getData: () => "Design\t₹1,200" },
    });

    expect(rows()).toEqual([{ name: "Design", qty: 1200 }]);
  });

  it("merges pasted cells into the rows it lands on", () => {
    render(
      <Lines
        initial={[
          { id: 7, name: "", note: "keep", qty: 0 },
          { id: 8, name: "old", qty: 1 },
          { id: 9, name: "last", qty: 5 },
        ]}
      />
    );

    fireEvent.paste(screen.getByLabelText("Item 0"), {
      clipboardData: { getData: () => "A\t2\nB\t3" },
    });

    expect(rows()).toEqual([
      { id: 7, name: "A", note: "keep", qty: 2 },
      { id: 8, name: "B", qty: 3 },
      { id: 9, name: "last", qty: 5 },
    ]);
  });

  it("adds rows past the end from the focused row", () => {
    render(<Lines initial={[{ name: "first", qty: 1 }, EMPTY_LINE]} />);

    fireEvent.paste(screen.getByLabelText("Item 1"), {
      clipboardData: { getData: () => "A\t2\nB\t3\nC\t4" },
    });

    expect(rows()).toEqual([
      { name: "first", qty: 1 },
      { name: "A", qty: 2 },
      { name: "B", qty: 3 },
      { name: "C", qty: 4 },
    ]);
  });

  it("leaves a paste a field already handled", () => {
    render(<Lines custom initial={[EMPTY_LINE]} />);

    fireEvent.paste(screen.getByLabelText("Custom 0"), {
      clipboardData: { getData: () => "A\t2\nB\t3" },
    });

    expect(rows()).toEqual([EMPTY_LINE]);
  });

  it("leaves a single-line paste to the field", () => {
    render(<Lines initial={[EMPTY_LINE]} />);

    const event = fireEvent.paste(screen.getByLabelText("Item 0"), {
      clipboardData: { getData: () => "Just a name" },
    });

    expect(event).toBe(true);
    expect(rows()).toEqual([EMPTY_LINE]);
  });
});
