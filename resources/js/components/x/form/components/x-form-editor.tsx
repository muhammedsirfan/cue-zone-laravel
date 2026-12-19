import { useRef } from "react";
import type {
  EditorFeatures,
  MinimalTiptapHandle,
} from "@/components/x/components/x-tiptap-editor";
import { XTiptapEditor } from "@/components/x/components/x-tiptap-editor";
import { useXField } from "../use-x-field";
import { useRegisterXFormFlush } from "../use-x-form-flush";

type XFormEditorProps = {
  name: string;
  label?: string;
  description?: string;
  /** Text direction of the editable area itself, for content that differs from the page. */
  dir?: "ltr" | "rtl" | "auto";
  /** Language of the content, set on the editable area rather than the label. */
  lang?: string;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
  /** Disable individual editor features, e.g. `{ image: false, table: false }`. */
  features?: EditorFeatures;
  /** Upload context for inserted images (`config/uploads.php` key). Default "editor". */
  uploadType?: string;
};

/**
 * Form-bound rich-text editor: reads/writes `data[name]` and shows
 * `errors[name]`. Delegates all UI to `XTiptapEditor`.
 *
 * The editor debounces `onChange`, so the pending value is registered with the
 * form and flushed just before submit (as well as on blur and on unmount).
 * Leaving the editor also runs Precognition validation for the field.
 */
export function XFormEditor({
  name,
  label,
  description,
  dir,
  lang,
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
  features,
  uploadType,
}: XFormEditorProps) {
  const field = useXField<string | null>(name);
  const editorRef = useRef<MinimalTiptapHandle>(null);

  useRegisterXFormFlush(() => editorRef.current?.flushChanges());

  return (
    <XTiptapEditor
      className={className}
      description={description}
      dir={dir}
      disabled={disabled || field.processing}
      error={field.error}
      features={features}
      id={name}
      label={label}
      lang={lang}
      onBlur={field.validate}
      onChange={field.setValue}
      placeholder={placeholder}
      ref={editorRef}
      required={required}
      uploadType={uploadType}
      value={field.value ?? ""}
      wrapperClassName={wrapperClassName}
    />
  );
}
