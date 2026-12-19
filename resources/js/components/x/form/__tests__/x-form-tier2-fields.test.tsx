import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { slugify } from "@/lib/slug";
import { XFormConditional } from "../components/x-form-conditional";
import { XFormInput } from "../components/x-form-input";
import { XFormKeyValue } from "../components/x-form-key-value";
import { XFormMoney } from "../components/x-form-money";
import { XFormRating } from "../components/x-form-rating";
import { XFormSlug } from "../components/x-form-slug";
import { XFormToggleGroup } from "../components/x-form-toggle-group";
import { FormDataProbe, SeedButton, TestForm } from "./test-harness";

describe("slugify", () => {
  it.each([
    ["Hello World", "hello-world"],
    ["Crème Brûlée", "creme-brulee"],
    ["  spaced  out  ", "spaced-out"],
    ["Already-slugged", "already-slugged"],
    ["symbols!@#$%here", "symbols-here"],
  ])("turns %s into %s", (input, expected) => {
    expect(slugify(input)).toBe(expected);
  });
});

describe("XFormSlug", () => {
  it("does not overwrite a slug that arrives after the first render", async () => {
    const user = userEvent.setup();

    // XFormSheet seeds the opened row in an effect, i.e. AFTER children first
    // render. A lock decided from the first render therefore saw an empty field,
    // concluded the slug was free to follow, and rewrote a hand-chosen slug the
    // moment the title changed. `SeedButton` stands in for that later write.
    render(
      <TestForm initialData={{ slug: "", title: "" }}>
        <XFormInput label="Title" name="title" />
        <XFormSlug from="title" name="slug" />
        <SeedButton
          values={{ slug: "the-original-url", title: "Some New Title" }}
        />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: "Seed" }));
    await user.type(screen.getByLabelText("Title"), "!");

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"slug":"the-original-url"'
    );
  });

  it("follows the source field until the slug is edited by hand", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ slug: "", title: "" }}>
        <XFormInput label="Title" name="title" />
        <XFormSlug from="title" name="slug" />
        <FormDataProbe />
      </TestForm>
    );

    await user.type(screen.getByLabelText("Title"), "Hello World");
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"slug":"hello-world"'
    );

    // Typing in the slug takes ownership; the title no longer drives it.
    await user.clear(screen.getByLabelText("Slug"));
    await user.type(screen.getByLabelText("Slug"), "custom");
    await user.type(screen.getByLabelText("Title"), " Again");

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"slug":"custom"'
    );
  });

  it("starts locked when the record already has a slug", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ slug: "existing-post", title: "Existing post" }}>
        <XFormInput label="Title" name="title" />
        <XFormSlug from="title" name="slug" />
        <FormDataProbe />
      </TestForm>
    );

    // A published URL must not change because someone fixed a typo in the title.
    await user.type(screen.getByLabelText("Title"), " updated");
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"slug":"existing-post"'
    );
  });
});

describe("XFormConditional", () => {
  it("renders its children only when the predicate passes", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ other: "", type: "" }}>
        <XFormInput label="Type" name="type" />
        <XFormConditional when={(data) => data.type === "other"}>
          <XFormInput label="Other" name="other" />
        </XFormConditional>
      </TestForm>
    );

    expect(screen.queryByLabelText("Other")).not.toBeInTheDocument();
    await user.type(screen.getByLabelText("Type"), "other");
    expect(screen.getByLabelText("Other")).toBeInTheDocument();
  });

  it("clears errors for fields it hides", () => {
    const forgetError = vi.fn();

    render(
      <TestForm forgetError={forgetError} initialData={{ type: "" }}>
        <XFormConditional clear={["other"]} when={(data) => data.type === "x"}>
          <XFormInput label="Other" name="other" />
        </XFormConditional>
      </TestForm>
    );

    // Otherwise a hidden field keeps a message the user cannot act on.
    expect(forgetError).toHaveBeenCalledWith("other");
  });

  it("clears nested errors under a cleared key when hidden", () => {
    const forgetError = vi.fn();

    render(
      <TestForm
        errors={{ options: "x", "options.0.name": "y", optionsExtra: "z" }}
        forgetError={forgetError}
        initialData={{ type: "" }}
      >
        <XFormConditional
          clear={["options"]}
          when={(data) => data.type === "x"}
        >
          <XFormInput label="Options" name="options" />
        </XFormConditional>
      </TestForm>
    );

    expect(forgetError).toHaveBeenCalledWith("options");
    expect(forgetError).toHaveBeenCalledWith("options.0.name");
    expect(forgetError).not.toHaveBeenCalledWith("optionsExtra");
  });
});

describe("XFormToggleGroup", () => {
  it("stores a single value and clears on re-press", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ view: null }}>
        <XFormToggleGroup
          label="View"
          name="view"
          options={[
            { label: "Grid", value: "grid" },
            { label: "List", value: "list" },
          ]}
        />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: "Grid" }));
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"view":"grid"}'
    );

    await user.click(screen.getByRole("button", { name: "List" }));
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"view":"list"}'
    );
  });
});

describe("XFormMoney", () => {
  it("groups thousands when idle and stores a plain number", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ price: 1234.5 }}>
        <XFormMoney label="Price" name="price" />
        <FormDataProbe />
      </TestForm>
    );

    const input = screen.getByLabelText("Price");
    expect(input).toHaveValue("1,234.50");

    // Focus drops the grouping so the caret does not jump while typing.
    await user.click(input);
    expect(input).toHaveValue("1234.5");

    await user.clear(input);
    await user.type(input, "99.95");
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"price":99.95}'
    );
  });
});

describe("XFormRating", () => {
  it("selects a rating and exposes it as a radio group", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ score: null }}>
        <XFormRating label="Score" name="score" />
        <FormDataProbe />
      </TestForm>
    );

    expect(
      screen.getByRole("radiogroup", { name: "Score" })
    ).toBeInTheDocument();
    await user.click(screen.getByRole("radio", { name: "4 of 5" }));
    expect(screen.getByTestId("form-data")).toHaveTextContent('{"score":4}');
  });
});

describe("XFormKeyValue", () => {
  it("adds rows shaped as key/value objects", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ meta: [] }}>
        <XFormKeyValue label="Metadata" name="meta" />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: /add row/iu }));
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '{"meta":[{"key":"","value":""}]}'
    );
  });
});
