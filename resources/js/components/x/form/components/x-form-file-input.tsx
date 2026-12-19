import {
  FileType as FileTypeValues,
  XFileUploader,
} from "@/components/x/components/x-file-uploader";
import { useXField } from "../use-x-field";

/**
 * Re-exported so callers can write `fileType={[FileType.IMAGE]}` alongside
 * `<XFormFileInput>` without a second import.
 */
export const FileType = FileTypeValues;
export type FileType = FileTypeValues;

type XFormFileInputProps = {
  name: string;
  label?: string;
  description?: string;
  /** Accepted kinds. Pass several to accept a mix (e.g. images and video). */
  fileType?: FileType[];
  /**
   * Server-side validation context sent to `POST /api/upload` (a key in
   * `config/uploads.php`, e.g. "avatar", "document"). Files upload immediately
   * and the form submits the returned `file_token`. Defaults to "image".
   */
  uploadType?: string;
  acceptTypes?: string;
  multiple?: boolean;
  maxFiles?: number;
  /** Card density for the rendered attachments. */
  size?: "default" | "sm" | "xs";
  wrapperClassName?: string;
  required?: boolean;
  /**
   * Resolved URLs for the references already in `value`, keyed by reference.
   * The stored value is a `disk:path` reference, which the browser cannot turn
   * into a URL on its own, so the page passes the server's resolution through
   * (e.g. `{ [product.image]: product.image_url }`).
   */
  previewUrls?: Record<string, string>;
  /** Pre-flight size cap in KB. The server remains authoritative. */
  maxSizeKb?: number;
};

/**
 * Form-bound file uploader: reads/writes `data[name]`, shows `errors[name]`,
 * and validates on change. Delegates all UI to `XFileUploader`.
 */
export function XFormFileInput({
  name,
  label,
  description,
  fileType,
  uploadType,
  acceptTypes,
  multiple,
  maxFiles,
  size,
  wrapperClassName,
  required,
  previewUrls,
  maxSizeKb,
}: XFormFileInputProps) {
  // The value is now a `file_token` (new upload) or a stored reference (edit) —
  // never a raw File, since uploads happen up-front via `POST /api/upload`.
  const field = useXField<string | string[] | null>(name);

  return (
    <XFileUploader
      acceptTypes={acceptTypes}
      description={description}
      error={field.error}
      fileType={fileType}
      label={label}
      maxFiles={maxFiles}
      maxSizeKb={maxSizeKb}
      multiple={multiple}
      onChange={field.setValueAndValidate}
      previewUrls={previewUrls}
      required={required}
      size={size}
      uploadType={uploadType ?? "image"}
      value={field.value ?? null}
      wrapperClassName={wrapperClassName}
    />
  );
}
