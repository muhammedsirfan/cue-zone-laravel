import { TextSelection } from "@tiptap/pm/state";
import type { Editor } from "@tiptap/react";

export type HeadingLevel = 1 | 2 | 3;

const LEADING_SPACE = /^\s*/u;
const TRAILING_SPACE = /\s*$/u;

/**
 * Toggles a heading on the selection. A heading is a whole block, so Tiptap's
 * own `toggleHeading` turns the entire paragraph into one even when only a few
 * words are selected. When the selection covers part of a top-level paragraph,
 * that part is split out into its own block first, and only it becomes the
 * heading. A cursor, a selection across blocks, a block inside a list or quote,
 * and a block that already is this heading keep the plain toggle.
 */
export function toggleHeading(editor: Editor, level: HeadingLevel) {
  editor
    .chain()
    .focus()
    .command(({ tr }) => {
      const { $from, $to, empty } = tr.selection;
      const block = $from.parent;

      if (
        empty ||
        $from.depth !== 1 ||
        !$from.sameParent($to) ||
        block.type.name !== "paragraph"
      ) {
        return true;
      }

      // Words picked by double-click or drag often carry a space at either end.
      const text = tr.doc.textBetween($from.pos, $to.pos);
      const from = $from.pos + (text.match(LEADING_SPACE)?.[0].length ?? 0);
      const to = $to.pos - (text.match(TRAILING_SPACE)?.[0].length ?? 0);

      if (from >= to) {
        return true;
      }

      // Split the end first so `from` keeps its position.
      if (to < $from.end()) {
        tr.split(to);
      }

      let shift = 0;

      if (from > $from.start()) {
        tr.split(from);
        // Closing one paragraph and opening the next adds two positions.
        shift = 2;
      }

      tr.setSelection(TextSelection.create(tr.doc, from + shift, to + shift));

      return true;
    })
    .toggleHeading({ level })
    .run();
}
