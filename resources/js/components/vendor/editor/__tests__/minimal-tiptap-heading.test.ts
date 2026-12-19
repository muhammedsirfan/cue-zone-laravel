import { TextSelection } from "@tiptap/pm/state";
import { Editor } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import { afterEach, describe, expect, it } from "vitest";
import { toggleHeading } from "@/components/vendor/editor/minimal-tiptap-heading";

// The trailing empty paragraph StarterKit keeps after a final heading is not
// what these tests are about.
const extensions = [StarterKit.configure({ trailingNode: false })];

let editor: Editor;

afterEach(() => editor.destroy());

/** Builds an editor and selects `selected`, the first match in the document. */
function editorWithSelection(html: string, selected: string) {
  editor = new Editor({ content: html, extensions });

  let found: { from: number; to: number } | null = null;

  editor.state.doc.descendants((node, pos) => {
    const index = node.isText ? (node.text?.indexOf(selected) ?? -1) : -1;

    if (!found && index >= 0) {
      found = { from: pos + index, to: pos + index + selected.length };
    }
  });

  if (!found) {
    throw new Error(`"${selected}" is not in the document.`);
  }

  const { from, to } = found;
  editor.view.dispatch(
    editor.state.tr.setSelection(
      TextSelection.create(editor.state.doc, from, to)
    )
  );

  return editor;
}

describe("toggleHeading", () => {
  it("turns only the selected words of a paragraph into a heading", () => {
    toggleHeading(editorWithSelection("<p>one two three</p>", "two "), 2);

    expect(editor.getHTML()).toBe("<p>one </p><h2>two</h2><p> three</p>");
  });

  it("splits only the side that has text left", () => {
    toggleHeading(editorWithSelection("<p>Title rest</p>", "Title"), 1);

    expect(editor.getHTML()).toBe("<h1>Title</h1><p> rest</p>");
  });

  it("keeps marks on the split text", () => {
    toggleHeading(
      editorWithSelection("<p>a <strong>bold</strong> b</p>", "bold"),
      3
    );

    expect(editor.getHTML()).toBe(
      "<p>a </p><h3><strong>bold</strong></h3><p> b</p>"
    );
  });

  it("turns the whole paragraph into a heading when all of it is selected", () => {
    toggleHeading(editorWithSelection("<p>whole</p>", "whole"), 1);

    expect(editor.getHTML()).toBe("<h1>whole</h1>");
  });

  it("turns a heading back into a paragraph without splitting it", () => {
    toggleHeading(editorWithSelection("<h2>one two</h2>", "two"), 2);

    expect(editor.getHTML()).toBe("<p>one two</p>");
  });

  it("converts the whole block for a cursor without a selection", () => {
    editor = new Editor({ content: "<p>cursor</p>", extensions });
    editor.commands.setTextSelection(3);

    toggleHeading(editor, 2);

    expect(editor.getHTML()).toBe("<h2>cursor</h2>");
  });

  it("converts every block of a selection that spans paragraphs", () => {
    editor = new Editor({
      content: "<p>first</p><p>second</p>",
      extensions,
    });
    editor.commands.setTextSelection({ from: 3, to: 12 });

    toggleHeading(editor, 1);

    expect(editor.getHTML()).toBe("<h1>first</h1><h1>second</h1>");
  });
});
