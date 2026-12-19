import { cn } from "cn";
import { memo } from "react";
import type { MinimalTiptapHandle } from "@/components/vendor/editor/minimal-tiptap";
import { MinimalTiptap } from "@/components/vendor/editor/minimal-tiptap";
import type { EditorFeatures } from "@/components/vendor/editor/minimal-tiptap-features";
import { toast } from "@/lib/toast";
import { uploadTemporaryFile } from "@/lib/upload";
import {
  fieldDescribedBy,
  fieldLabelId,
  fieldSurface,
  fieldSurfaceInvalid,
  fieldSurfaceRings,
  XField,
} from "./x-field";

export type { MinimalTiptapHandle } from "@/components/vendor/editor/minimal-tiptap";
export type {
  EditorFeature,
  EditorFeatures,
} from "@/components/vendor/editor/minimal-tiptap-features";

export type XTiptapEditorProps = {
  label?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  value: string;
  onChange: (value: string) => void;
  /** Fired when focus leaves the editor (used to trigger validation). */
  onBlur?: () => void;
  placeholder?: string;
  description?: string;
  dir?: "ltr" | "rtl" | "auto";
  lang?: string;
  id?: string;
  className?: string;
  wrapperClassName?: string;
  /** Disable individual editor features, e.g. `{ image: false, table: false }`. */
  features?: EditorFeatures;
  /** Imperative handle; `flushChanges()` emits the pending debounced change. */
  ref?: React.Ref<MinimalTiptapHandle>;
  /**
   * Upload context for inserted images (a `config/uploads.php` key). Images
   * upload to `/api/upload` on insert and the editor embeds the temp URL — no
   * base64. Defaults to "editor".
   */
  uploadType?: string;
};

/**
 * Standalone controlled rich-text editor with label + error. Use directly
 * (`value`/`onChange`/`error`) or via `XFormEditor`.
 */
function XTiptapEditorImpl({
  label,
  description,
  dir,
  lang,
  required,
  error,
  disabled,
  value,
  onChange,
  onBlur,
  placeholder,
  id,
  className,
  wrapperClassName,
  features,
  ref,
  uploadType = "editor",
}: XTiptapEditorProps) {
  const handleImageUpload = async (file: File): Promise<string> => {
    // The editor shows nothing while an image uploads, so the toast is the only
    // progress affordance. `toast.promise` re-throws, keeping Tiptap's own
    // failure handling intact.
    const { url } = await toast.promise(uploadTemporaryFile(file, uploadType), {
      error: (reason) =>
        reason instanceof Error
          ? reason.message
          : "The image could not be uploaded.",
      loading: "Uploading image…",
      success: "Image uploaded",
    });

    return url;
  };

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
    >
      {/* biome-ignore lint/a11y/noStaticElementInteractions: transparent wrapper that only forwards the editor's focusout */}
      <div
        onBlur={(event) => {
          // React's onBlur is focusout, so it also fires when focus moves from
          // the contenteditable to a toolbar button (and back). Only treat the
          // editor as blurred once focus leaves the whole control, otherwise
          // every toolbar click would run validation mid-edit.
          if (!event.currentTarget.contains(event.relatedTarget)) {
            onBlur?.();
          }
        }}
      >
        <MinimalTiptap
          // The editor renders its own shell, so the field surface is applied
          // here rather than inside the vendored component: same border colour,
          // background, radius, focus ring and invalid ring as every other
          // control. Toolbar and counter sit on it like `InputGroup` addons.
          className={cn(
            fieldSurface,
            fieldSurfaceRings,
            error && fieldSurfaceInvalid,
            className
          )}
          content={value}
          describedBy={fieldDescribedBy({ description, error, id })}
          dir={dir}
          editable={!disabled}
          features={features}
          id={id}
          invalid={Boolean(error)}
          labelledBy={label ? fieldLabelId(id) : undefined}
          lang={lang}
          onChange={onChange}
          onImageUpload={handleImageUpload}
          placeholder={placeholder}
          ref={ref}
          required={required}
        />
      </div>
    </XField>
  );
}

/**
 * Memoised: mounting/updating the Tiptap editor is by far the most expensive
 * render in any form that contains one. Its wrapper's `onChange`/`onBlur` are
 * stable via `useXField`, so an unrelated field's keystroke no longer reaches it.
 */
export const XTiptapEditor = memo(XTiptapEditorImpl);
