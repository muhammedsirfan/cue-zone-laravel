"use client";
import Highlight from "@tiptap/extension-highlight";
import Image from "@tiptap/extension-image";
import { TaskItem, TaskList } from "@tiptap/extension-list";
import Subscript from "@tiptap/extension-subscript";
import Superscript from "@tiptap/extension-superscript";
import { TableKit } from "@tiptap/extension-table";
import TextAlign from "@tiptap/extension-text-align";
import { Color, TextStyle } from "@tiptap/extension-text-style";
import { CharacterCount, Placeholder, Selection } from "@tiptap/extensions";
import {
  EditorContent,
  EditorContext,
  useCurrentEditor,
  useEditor,
  useEditorState,
} from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import { cn } from "cn";
import type { Ref } from "react";
import {
  useCallback,
  useEffect,
  useImperativeHandle,
  useMemo,
  useRef,
  useState,
} from "react";
import { useDebouncedCallback } from "use-debounce";
import { TooltipProvider } from "@/components/shadcn/ui/tooltip";
import { ColorDialog, ImageDialog, LinkDialog } from "./minimal-tiptap-dialogs";
import type { EditorFeature, EditorFeatures } from "./minimal-tiptap-features";
import { hasFeature } from "./minimal-tiptap-features";
import {
  LinkBubbleMenu,
  MinimalTiptapTableControls,
  MinimalTiptapToolbar,
} from "./minimal-tiptap-toolbar";

/**
 * How long the editor waits after the last keystroke before serializing the
 * document and calling `onChange`. Pending changes are always flushed on blur,
 * on unmount, and on demand via `MinimalTiptapHandle.flushChanges()`.
 */
const DEFAULT_CHANGE_DEBOUNCE_MS = 300;

export type MinimalTiptapHandle = {
  /** Emit any pending debounced change immediately (e.g. before submitting). */
  flushChanges: () => void;
};

type MinimalTiptapProps = {
  /** Debounce window for `onChange`, in ms. See `DEFAULT_CHANGE_DEBOUNCE_MS`. */
  changeDebounceMs?: number;
  className?: string;
  content?: string;
  editable?: boolean;
  /** Disable individual features, e.g. `{ image: false, table: false }`. */
  features?: EditorFeatures;
  /** Caps the document length and shows a live counter under the editor. */
  maxLength?: number;
  onBlur?: () => void;
  /** Forwarded onto the contenteditable so a field wrapper can label it. */
  id?: string;
  /** `aria-describedby` for the contenteditable (error / description ids). */
  describedBy?: string;
  /** Text direction of the contenteditable, when it differs from the page. */
  dir?: "ltr" | "rtl" | "auto";
  /** Language of the contenteditable's content. */
  lang?: string;
  /** `aria-labelledby` for the contenteditable: a `<label for>` cannot name a div. */
  labelledBy?: string;
  invalid?: boolean;
  required?: boolean;
  onChange?: (content: string) => void;
  placeholder?: string;
  ref?: Ref<MinimalTiptapHandle>;
  /**
   * Upload an inserted image and resolve to the URL to embed. When provided,
   * images upload immediately (no base64 is written into the content). Reject
   * to abort insertion (the caller is expected to surface the error).
   */
  onImageUpload?: (file: File) => Promise<string>;
};

/** Live character count, subscribed on its own so typing re-renders only this. */
function CharacterCounter({ maxLength }: { maxLength: number }) {
  const { editor } = useCurrentEditor();
  const characters = useEditorState({
    editor,
    selector: ({ editor: e }) => e?.storage.characterCount.characters() ?? 0,
  });

  return (
    <output className="text-muted-foreground block border-t px-3 py-1.5 text-end text-xs">
      {characters} / {maxLength}
    </output>
  );
}

function MinimalTiptap({
  changeDebounceMs = DEFAULT_CHANGE_DEBOUNCE_MS,
  content = "",
  onBlur,
  onChange,
  placeholder = "Start typing...",
  editable = true,
  className,
  features,
  maxLength,
  ref,
  onImageUpload,
  id,
  describedBy,
  dir,
  lang,
  labelledBy,
  invalid,
  required,
}: MinimalTiptapProps) {
  const has = useCallback(
    (feature: EditorFeature) => hasFeature(features, feature),
    [features]
  );

  const [isLinkDialogOpen, setIsLinkDialogOpen] = useState(false);
  const [isImageDialogOpen, setIsImageDialogOpen] = useState(false);
  const [isColorDialogOpen, setIsColorDialogOpen] = useState(false);

  // Kept in refs so a changed handler never re-creates the debounced callback
  // (which would drop a pending change).
  const onChangeRef = useRef(onChange);
  onChangeRef.current = onChange;
  const onBlurRef = useRef(onBlur);
  onBlurRef.current = onBlur;

  // The last HTML we handed to the parent. The `content` prop echoes back
  // through the form, and that echo must not be mistaken for an external change
  // — re-seeding the document mid-sentence would drop the cursor to the start.
  const emittedRef = useRef(content);

  const emitChange = useDebouncedCallback((html: string) => {
    emittedRef.current = html;
    onChangeRef.current?.(html);
  }, changeDebounceMs);

  useImperativeHandle(ref, () => ({ flushChanges: () => emitChange.flush() }), [
    emitChange,
  ]);

  // Never lose the last edit: unmounting (dialog closed, page left) flushes.
  useEffect(() => () => emitChange.flush(), [emitChange]);

  const editor = useEditor({
    content,
    editable,
    editorProps: {
      attributes: {
        class: cn(
          "tiptap-editor prose prose-sm dark:prose-invert text-foreground mx-auto max-w-full focus:outline-none",
          "min-h-[200px] p-4"
        ),
        // ProseMirror renders the contenteditable itself, so field semantics
        // have to be threaded through here rather than set on a wrapper.
        ...(id ? { id } : {}),
        ...(dir ? { dir } : {}),
        ...(lang ? { lang } : {}),
        ...(describedBy ? { "aria-describedby": describedBy } : {}),
        ...(labelledBy ? { "aria-labelledby": labelledBy } : {}),
        ...(invalid ? { "aria-invalid": "true" } : {}),
        ...(required ? { "aria-required": "true" } : {}),
      },
    },
    extensions: [
      StarterKit.configure({
        blockquote: has("blockquote") ? undefined : false,
        bold: has("bold") ? undefined : false,
        bulletList: has("bulletList") ? undefined : false,
        code: has("code") ? undefined : false,
        codeBlock: has("codeBlock") ? undefined : false,
        heading: has("heading") ? undefined : false,
        horizontalRule: has("horizontalRule") ? undefined : false,
        italic: has("italic") ? undefined : false,
        link: has("link") ? { openOnClick: false } : false,
        orderedList: has("orderedList") ? undefined : false,
        strike: has("strikethrough") ? undefined : false,
        underline: has("underline") ? undefined : false,
        undoRedo: has("undoRedo") ? undefined : false,
      }),
      ...(has("taskList")
        ? [TaskList, TaskItem.configure({ nested: true })]
        : []),
      ...(has("color") ? [TextStyle, Color] : []),
      ...(has("highlight") ? [Highlight.configure({ multicolor: true })] : []),
      ...(has("textAlign")
        ? [TextAlign.configure({ types: ["heading", "paragraph"] })]
        : []),
      ...(has("image")
        ? [
            Image.configure({
              allowBase64: true,
              HTMLAttributes: { class: "tiptap-image" },
              inline: false,
            }),
          ]
        : []),
      // `TableKit` registers the table node plus its row/header/cell nodes.
      ...(has("table")
        ? [TableKit.configure({ table: { resizable: true } })]
        : []),
      ...(has("superscript") ? [Superscript] : []),
      ...(has("subscript") ? [Subscript] : []),
      Placeholder.configure({ placeholder }),
      // Keeps the current selection visible while focus sits in the toolbar or
      // one of the dialogs below.
      Selection,
      ...(maxLength ? [CharacterCount.configure({ limit: maxLength })] : []),
    ],
    // Render on mount in the browser, but never during SSR — an immediate
    // server render would not match the client and breaks hydration.
    immediatelyRender: typeof document !== "undefined",
    onBlur: () => {
      // Leaving the editor is a commit point; don't make the form wait.
      emitChange.flush();
      onBlurRef.current?.();
    },
    onUpdate: ({ editor: e }) => {
      emitChange(e.getHTML());
    },
  });

  // `useEditor`'s `content` is an INITIAL value only, so the document ignored
  // every later change to the prop: Reset left the rich text as the user had
  // typed it while every other field went back, and reopening a dialog on a
  // different row showed the previous row's body.
  useEffect(() => {
    if (!editor || content === emittedRef.current) {
      return;
    }

    // A queued keystroke would otherwise fire after this and push the document
    // we just replaced straight back to the parent.
    emitChange.cancel();
    emittedRef.current = content;
    editor.commands.setContent(content, { emitUpdate: false });
  }, [content, editor, emitChange]);

  const editorContext = useMemo(() => ({ editor }), [editor]);

  if (!editor) {
    return null;
  }

  return (
    <EditorContext.Provider value={editorContext}>
      <TooltipProvider>
        <div className={cn("overflow-hidden rounded-lg border", className)}>
          {editable && (
            <MinimalTiptapToolbar
              features={features}
              onOpenColorDialog={() => setIsColorDialogOpen(true)}
              onOpenImageDialog={() => setIsImageDialogOpen(true)}
              onOpenLinkDialog={() => setIsLinkDialogOpen(true)}
            />
          )}

          {editable && has("table") && <MinimalTiptapTableControls />}

          {editable && has("link") && (
            <LinkBubbleMenu onEdit={() => setIsLinkDialogOpen(true)} />
          )}

          <EditorContent editor={editor} />

          {maxLength ? <CharacterCounter maxLength={maxLength} /> : null}
        </div>

        <ColorDialog
          onOpenChange={setIsColorDialogOpen}
          open={isColorDialogOpen}
        />
        <LinkDialog
          onOpenChange={setIsLinkDialogOpen}
          open={isLinkDialogOpen}
        />
        <ImageDialog
          onImageUpload={onImageUpload}
          onOpenChange={setIsImageDialogOpen}
          open={isImageDialogOpen}
        />
      </TooltipProvider>
    </EditorContext.Provider>
  );
}

export { MinimalTiptap, type MinimalTiptapProps };
