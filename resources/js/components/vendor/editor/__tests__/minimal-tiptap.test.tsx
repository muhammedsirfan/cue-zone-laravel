import { act, fireEvent, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { createRef } from "react";
import { describe, expect, it, vi } from "vitest";
import type { MinimalTiptapHandle } from "@/components/vendor/editor/minimal-tiptap";
import { MinimalTiptap } from "@/components/vendor/editor/minimal-tiptap";

const BOLD_LABEL = /bold/iu;
const TABLE_LABEL = /insert table/iu;
const IMAGE_LABEL = /add image/iu;
const IMAGE_URL_LABEL = /image url/iu;
const INSERT_URL_LABEL = /insert from url/iu;
const LINK_LABEL = /add link/iu;
const REMOVE_LINK_LABEL = /remove link/iu;
const URL_LABEL = /^url$/iu;

/** The contenteditable ProseMirror renders inside `MinimalTiptap`. */
function editorElement(): HTMLElement {
  const element = document.querySelector<HTMLElement>(".tiptap-editor");

  if (!element) {
    throw new Error("The editor did not render a contenteditable.");
  }

  return element;
}

/**
 * Mutates the document through plain DOM interaction (the image dialog), which
 * is the only ProseMirror-independent way to trigger `onUpdate` in jsdom.
 */
async function insertAnImage(user: ReturnType<typeof userEvent.setup>) {
  await user.click(screen.getByRole("button", { name: IMAGE_LABEL }));
  await user.type(
    await screen.findByLabelText(IMAGE_URL_LABEL),
    "https://example.com/a.png"
  );
  await user.click(screen.getByRole("button", { name: INSERT_URL_LABEL }));
}

describe("MinimalTiptap", () => {
  it("renders the supplied content", () => {
    render(<MinimalTiptap content="<p>hello world</p>" />);

    expect(screen.getByText("hello world")).toBeInTheDocument();
  });

  it("re-seeds the document when the content prop changes", () => {
    // `useEditor`'s `content` is an initial value only, so the document used to
    // ignore every later prop change: a form Reset restored every other field
    // and left the rich text as the user had typed it, and reopening an edit
    // dialog on a different row still showed the previous row's body.
    const { rerender } = render(<MinimalTiptap content="<p>first row</p>" />);

    rerender(<MinimalTiptap content="<p>second row</p>" />);

    expect(screen.getByText("second row")).toBeInTheDocument();
    expect(screen.queryByText("first row")).toBeNull();
  });

  it("does not re-seed when the parent echoes back what the editor emitted", async () => {
    // The parent feeds our own HTML straight back as `content`. Treating that
    // echo as an external change would replace the document on every debounce
    // tick and send the cursor to the start of the field mid-sentence.
    const user = userEvent.setup();
    const onChange = vi.fn();

    const { rerender } = render(
      <MinimalTiptap changeDebounceMs={0} content="" onChange={onChange} />
    );

    await insertAnImage(user);
    await act(() => vi.waitFor(() => expect(onChange).toHaveBeenCalled()));

    const emitted = onChange.mock.calls.at(-1)?.[0] as string;

    rerender(
      <MinimalTiptap
        changeDebounceMs={0}
        content={emitted}
        onChange={onChange}
      />
    );

    expect(editorElement().querySelector("img")).not.toBeNull();
  });

  it("drops the toolbar buttons for disabled features", () => {
    render(
      <MinimalTiptap
        content="<p>hello</p>"
        features={{ image: false, table: false }}
      />
    );

    expect(screen.queryByRole("button", { name: TABLE_LABEL })).toBeNull();
    expect(screen.queryByRole("button", { name: IMAGE_LABEL })).toBeNull();
    expect(
      screen.getByRole("button", { name: BOLD_LABEL })
    ).toBeInTheDocument();
  });

  it("re-renders the toolbar when a mark is toggled", async () => {
    const user = userEvent.setup();
    render(<MinimalTiptap content="<p>hello</p>" />);

    const bold = screen.getByRole("button", { name: BOLD_LABEL });
    expect(bold).toHaveAttribute("aria-pressed", "false");

    await user.click(bold);

    // Guards the `useEditorState` subscription: v3 does not re-render on
    // transactions by default, so without it this stays "false".
    expect(bold).toHaveAttribute("aria-pressed", "true");
  });

  it("splits the block on Enter", () => {
    render(<MinimalTiptap content="<p>hello</p>" />);
    const editor = editorElement();
    editor.focus();

    fireEvent.keyDown(editor, { code: "Enter", key: "Enter", keyCode: 13 });

    expect(editor.querySelectorAll("p")).toHaveLength(2);
  });

  it("wraps the block in a list from the toolbar", async () => {
    const user = userEvent.setup();
    render(<MinimalTiptap content="<p>hello</p>" />);

    await user.click(screen.getByRole("button", { name: /bullet list/iu }));

    expect(editorElement().querySelector("ul li")).toBeInTheDocument();
  });

  it("counts characters when a maxLength is given", () => {
    render(<MinimalTiptap content="<p>hello</p>" maxLength={100} />);

    expect(screen.getByText("5 / 100")).toBeInTheDocument();
  });
});

describe("debounced onChange", () => {
  // These used to assert "has not fired yet" against the component's real
  // 300ms default, which only holds while the interaction that starts the timer
  // returns inside that window. Idle, the closing click takes ~70ms; on a
  // loaded machine the same click measured 290-420ms and the assertion failed.
  //
  // Widening the window makes "not yet" a fact rather than a wager on how busy
  // the machine is, and the clock is advanced explicitly to prove the emit.
  const WINDOW_MS = 10_000;

  it("does not fire on the edit itself, then fires once", async () => {
    // `shouldAdvanceTime` keeps Testing Library's polling alive: it only
    // recognises a frozen clock when a global `jest` object exists, which
    // Vitest has no reason to provide, so a fully frozen clock hangs findBy*.
    vi.useFakeTimers({ shouldAdvanceTime: true });

    try {
      const user = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
      const onChange = vi.fn();
      render(
        <MinimalTiptap
          changeDebounceMs={WINDOW_MS}
          content="<p>hello</p>"
          onChange={onChange}
        />
      );

      await insertAnImage(user);

      expect(onChange).not.toHaveBeenCalled();

      await act(async () => {
        await vi.advanceTimersByTimeAsync(WINDOW_MS);
      });

      expect(onChange).toHaveBeenCalledTimes(1);
      expect(onChange.mock.calls[0][0]).toContain("example.com/a.png");
    } finally {
      vi.useRealTimers();
    }
  });

  it("flushChanges() emits immediately — this is what submit calls", async () => {
    // No clock control needed: the window is long enough that only the flush
    // can have emitted.
    const user = userEvent.setup();
    const onChange = vi.fn();
    const ref = createRef<MinimalTiptapHandle>();
    render(
      <MinimalTiptap
        changeDebounceMs={WINDOW_MS}
        content="<p>hello</p>"
        onChange={onChange}
        ref={ref}
      />
    );

    await insertAnImage(user);
    expect(onChange).not.toHaveBeenCalled();

    act(() => ref.current?.flushChanges());

    expect(onChange).toHaveBeenCalledTimes(1);
  });
});

describe("links", () => {
  async function submitLinkDialog(
    user: ReturnType<typeof userEvent.setup>,
    url: string
  ) {
    await user.click(screen.getByRole("button", { name: LINK_LABEL }));
    await user.type(await screen.findByLabelText(URL_LABEL), url);
    await user.click(screen.getByRole("button", { name: LINK_LABEL }));
  }

  it("writes the URL as linked text when nothing is selected", async () => {
    const user = userEvent.setup();
    render(<MinimalTiptap content="<p></p>" />);

    await submitLinkDialog(user, "https://example.com");

    const link = editorElement().querySelector("a");
    expect(link).toHaveAttribute("href", "https://example.com");
    expect(link).toHaveTextContent("https://example.com");
  });

  it("removes the link the cursor sits in, without a selection", async () => {
    const user = userEvent.setup();
    render(
      <MinimalTiptap content='<p><a href="https://example.com">site</a></p>' />
    );
    editorElement().focus();

    // The toolbar and the bubble menu both offer the link controls once the
    // cursor is inside a link; either entry point is fine here.
    await user.click(screen.getAllByRole("button", { name: /edit link/iu })[0]);
    await user.click(
      (await screen.findAllByRole("button", { name: REMOVE_LINK_LABEL }))[0]
    );

    expect(editorElement().querySelector("a")).toBeNull();
    expect(editorElement()).toHaveTextContent("site");
  });
});
