/** Toggleable editor features. Any set to `false` hides its extension + button. */
export type EditorFeature =
  | "bold"
  | "italic"
  | "underline"
  | "strikethrough"
  | "code"
  | "highlight"
  | "color"
  | "heading"
  | "bulletList"
  | "orderedList"
  | "taskList"
  | "blockquote"
  | "codeBlock"
  | "textAlign"
  | "superscript"
  | "subscript"
  | "link"
  | "image"
  | "table"
  | "horizontalRule"
  | "clearFormatting"
  | "undoRedo";

export type EditorFeatures = Partial<Record<EditorFeature, boolean>>;

/**
 * A feature is on unless it was explicitly disabled, so callers only ever pass
 * the ones they want gone.
 */
export function hasFeature(
  features: EditorFeatures | undefined,
  feature: EditorFeature
): boolean {
  return features?.[feature] !== false;
}
