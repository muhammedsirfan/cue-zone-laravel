import { cn } from "cn";
import {
  Eye,
  FileText,
  Image as ImageIcon,
  Upload,
  Video,
  X,
} from "lucide-react";
import {
  type ChangeEvent,
  type DragEvent,
  memo,
  type ReactNode,
  useCallback,
  useEffect,
  useId,
  useRef,
  useState,
} from "react";
import {
  Attachment,
  AttachmentAction,
  AttachmentActions,
  AttachmentContent,
  AttachmentDescription,
  AttachmentGroup,
  AttachmentMedia,
  AttachmentTitle,
} from "@/components/shadcn/ui/attachment";
import { toast } from "@/lib/toast";
import { type UploadedFile, uploadTemporaryFile } from "@/lib/upload";
import { fieldDescribedBy, XField } from "./x-field";

export const FileType = {
  IMAGE: "image",
  PDF: "pdf",
  VIDEO: "video",
} as const;

export type FileType = (typeof FileType)[keyof typeof FileType];

type AttachmentSize = "default" | "sm" | "xs";
type FileKind = "image" | "video" | "pdf" | "file";
type ItemStatus = "done" | "uploading" | "error";

/**
 * Form value: a stored `disk:path` reference (on edit) or a `file_token` (new).
 * Never a URL — see App\Support\Uploads\StoredFile for why the reference is
 * what round-trips.
 */
type UploadValue = string | string[] | null;

const IMAGE_EXT_REGEX = /\.(png|jpe?g|gif|webp|avif|svg|bmp)$/iu;
const VIDEO_EXT_REGEX = /\.(mp4|webm|mov|avi|mkv|m4v)$/iu;
const PDF_EXT_REGEX = /\.pdf$/iu;
const HTTP_REGEX = /^https?:\/\//iu;
const STORED_REFERENCE_REGEX = /\/|^https?:/iu;
const QUERY_OR_HASH_REGEX = /[?#]/u;

/** Stable default, so it does not re-trigger the size-probe effect each render. */
const NO_PREVIEW_URLS: Record<string, string> = {};

const KIND_ICON: Record<FileKind, typeof FileText> = {
  file: FileText,
  image: ImageIcon,
  pdf: FileText,
  video: Video,
};

const KIND_BY_FILE_TYPE: Record<FileType, FileKind> = {
  [FileType.IMAGE]: "image",
  [FileType.VIDEO]: "video",
  [FileType.PDF]: "pdf",
};

const FILE_CONFIG: Record<
  FileType,
  { accept: string; label: string; description: string; upload: string }
> = {
  [FileType.IMAGE]: {
    accept: "image/*",
    description: "PNG, JPG, GIF up to 5MB",
    label: "Image",
    upload: "image",
  },
  [FileType.VIDEO]: {
    accept: "video/*",
    description: "MP4, AVI, MOV up to 50MB",
    label: "Video",
    upload: "video",
  },
  [FileType.PDF]: {
    accept: ".pdf",
    description: "PDF files up to 10MB",
    label: "PDF Document",
    upload: "PDF",
  },
};

/**
 * A URL for a stored reference. A `disk:path` reference cannot be resolved in
 * the browser — only the server knows whether the disk is public or needs a
 * signed link — so the page supplies the mapping.
 */
function resolveUrl(
  reference: string,
  previewUrls: Record<string, string>
): string {
  const supplied = previewUrls[reference];
  if (supplied) {
    return supplied;
  }
  // A plain URL or root-relative path is already renderable.
  return HTTP_REGEX.test(reference) || reference.startsWith("/")
    ? reference
    : "";
}

function getFileName(reference: string): string {
  return reference.split("/").pop() || "file";
}

/** Human-readable size cap, mirroring `config/uploads.php` for a pre-flight check. */
const MAX_SIZE_KB_BY_FILE_TYPE: Record<FileType, number> = {
  [FileType.IMAGE]: 5120,
  [FileType.VIDEO]: 51_200,
  [FileType.PDF]: 10_240,
};

function isStoredReference(value: string): boolean {
  return STORED_REFERENCE_REGEX.test(value);
}

/** Uppercased file extension (e.g. "PNG"), or "" when the name has none. */
function getExtension(name: string): string {
  const [withoutQuery] = name.split(QUERY_OR_HASH_REGEX);
  const parts = withoutQuery.split(".");
  return parts.length > 1 ? (parts.pop() ?? "").toUpperCase() : "";
}

/** Short type label for a card: the extension, falling back to the kind. */
function typeLabel(name: string, kind: FileKind): string {
  return getExtension(name) || kind.toUpperCase();
}

const BARE_EXTENSION_REGEX = /^\.[A-Za-z0-9]+$/u;

/**
 * Nouns for a caller-supplied `acceptTypes` of bare extensions —
 * ".xlsx,.csv" reads "XLSX or CSV" — or null when the list is absent or
 * carries wildcard types the configured kinds still cover.
 */
function acceptNoun(acceptTypes?: string): string | null {
  if (!acceptTypes) {
    return null;
  }
  const extensions = acceptTypes.split(",").map((token) => token.trim());
  if (!extensions.every((token) => BARE_EXTENSION_REGEX.test(token))) {
    return null;
  }
  return extensions.map((token) => token.slice(1).toUpperCase()).join(" or ");
}

function detectKind(name: string, fallback: FileType): FileKind {
  if (IMAGE_EXT_REGEX.test(name)) {
    return "image";
  }
  if (VIDEO_EXT_REGEX.test(name)) {
    return "video";
  }
  if (PDF_EXT_REGEX.test(name)) {
    return "pdf";
  }
  return KIND_BY_FILE_TYPE[fallback] ?? "file";
}

/** Normalize the form value into the list of committed references to render. */
function toCommittedList(value: UploadValue, multiple: boolean): string[] {
  if (multiple) {
    return (Array.isArray(value) ? value : []).filter(Boolean);
  }
  return typeof value === "string" && value !== "" ? [value] : [];
}

function formatBytes(bytes: number): string {
  if (bytes <= 0) {
    return "0 B";
  }
  const units = ["B", "KB", "MB", "GB", "TB"];
  const exponent = Math.min(
    Math.floor(Math.log(bytes) / Math.log(1024)),
    units.length - 1
  );
  const value = bytes / 1024 ** exponent;
  return `${value.toFixed(exponent === 0 ? 0 : 1)} ${units[exponent]}`;
}

/** A single card in the list — one committed value or one in-flight upload. */
type DisplayItem = {
  key: string;
  name: string;
  url: string;
  kind: FileKind;
  status: ItemStatus;
  description: string;
  onRemove: () => void;
};

type AttachmentCardProps = {
  item: DisplayItem;
  size: AttachmentSize;
  className?: string;
};

function AttachmentCard({ item, size, className }: AttachmentCardProps) {
  const { name, url, kind, status } = item;
  const Icon = KIND_ICON[kind];
  const isVisual = kind === "image" || kind === "video";
  const canView = status === "done" && url !== "";

  let media: ReactNode = <Icon />;
  if (kind === "image" && url) {
    media = <img alt={name} height={40} src={url} width={40} />;
  } else if (kind === "video" && url) {
    media = (
      <>
        <video
          className="aspect-square h-full w-full object-cover"
          muted
          src={url}
        />
        <span className="absolute inset-0 flex items-center justify-center bg-black/20">
          <Video className="size-4 text-white" />
        </span>
      </>
    );
  }

  return (
    <Attachment
      className={cn("max-w-full", className)}
      size={size}
      state={status}
    >
      <AttachmentMedia variant={isVisual ? "image" : "icon"}>
        {media}
      </AttachmentMedia>
      <AttachmentContent>
        <AttachmentTitle>{name}</AttachmentTitle>
        <AttachmentDescription>{item.description}</AttachmentDescription>
      </AttachmentContent>
      <AttachmentActions>
        {canView && (
          <AttachmentAction
            aria-label={`View ${name}`}
            onClick={() => window.open(url, "_blank", "noopener,noreferrer")}
            type="button"
          >
            <Eye />
          </AttachmentAction>
        )}
        <AttachmentAction
          aria-label={`Remove ${name}`}
          onClick={item.onRemove}
          type="button"
        >
          <X />
        </AttachmentAction>
      </AttachmentActions>
    </Attachment>
  );
}

type DropzoneProps = {
  id: string;
  /** `aria-describedby` for the file input, so errors are announced. */
  describedBy?: string;
  invalid?: boolean;
  accept: string;
  multiple: boolean;
  compact: boolean;
  primary: string;
  secondary: string;
  onFiles: (files: FileList | null) => void;
};

function Dropzone({
  id,
  describedBy,
  invalid,
  accept,
  multiple,
  compact,
  primary,
  secondary,
  onFiles,
}: DropzoneProps) {
  const [isDragging, setIsDragging] = useState(false);

  const onDrop = (event: DragEvent<HTMLDivElement>) => {
    event.preventDefault();
    setIsDragging(false);
    onFiles(event.dataTransfer.files);
  };

  return (
    // biome-ignore lint/a11y/noStaticElementInteractions: drag-and-drop zone; the overlaid file input is the real focusable/clickable control.
    <div
      className={cn(
        "border-input bg-muted/20 hover:border-foreground hover:bg-muted/40 relative rounded-md border-2 border-dashed text-center transition-colors",
        compact ? "p-4" : "p-6",
        isDragging && "border-foreground bg-muted/50"
      )}
      onDragLeave={(event) => {
        event.preventDefault();
        setIsDragging(false);
      }}
      onDragOver={(event) => {
        event.preventDefault();
        setIsDragging(true);
      }}
      onDrop={onDrop}
    >
      <input
        accept={accept}
        aria-describedby={describedBy}
        aria-invalid={invalid || undefined}
        className="absolute inset-0 h-full w-full cursor-pointer opacity-0"
        id={id}
        multiple={multiple}
        onChange={(event: ChangeEvent<HTMLInputElement>) => {
          onFiles(event.target.files);
          // Allow re-selecting the same file after a remove.
          event.target.value = "";
        }}
        type="file"
      />
      <Upload
        className={cn(
          "text-muted-foreground mx-auto mb-2",
          compact ? "size-5" : "size-7"
        )}
      />
      <p className="text-foreground text-sm font-medium">{primary}</p>
      <p className="text-muted-foreground text-xs">{secondary}</p>
    </div>
  );
}

/**
 * Files within the size cap, reporting the ones dropped. Catching this here
 * spares the user uploading a whole file only to earn a 422; the server still
 * enforces the real per-type limit.
 */
function rejectOversize(files: File[], sizeLimitKb: number): File[] {
  const limitBytes = sizeLimitKb * 1024;

  return files.filter((file) => {
    if (file.size > limitBytes) {
      toast.error(
        `${file.name} is ${formatBytes(file.size)} — the limit is ${formatBytes(limitBytes)}.`
      );
      return false;
    }
    return true;
  });
}

type PendingUpload = {
  id: string;
  name: string;
  size: number;
  previewUrl: string;
  status: "uploading" | "error";
  /** Bytes sent so far, as a percentage. Absent until the first event. */
  progress?: number;
  error?: string;
  controller: AbortController;
};

type FileUploaderProps = {
  value: UploadValue;
  onChange: (value: UploadValue) => void;
  /** Server-side validation context sent to `POST /api/upload` (config key). */
  uploadType: string;
  /** One kind, or several to accept a mix (e.g. images *and* video). */
  fileType?: FileType | FileType[];
  error?: string;
  label?: string;
  description?: string;
  required?: boolean;
  acceptTypes?: string;
  multiple?: boolean;
  maxFiles?: number;
  /** Card density for the rendered attachments. */
  size?: AttachmentSize;
  wrapperClassName?: string;
  /**
   * Resolved URLs for the references in `value`, keyed by reference. Supplied
   * by the server because a `disk:path` reference is not resolvable in the
   * browser — a private disk needs a freshly signed link.
   */
  previewUrls?: Record<string, string>;
  /** Pre-flight size cap in KB. The server remains authoritative. */
  maxSizeKb?: number;
};

function XFileUploaderImpl({
  value,
  onChange,
  uploadType,
  error: formError,
  label,
  description,
  fileType = FileType.IMAGE,
  required = false,
  acceptTypes,
  multiple = false,
  maxFiles = 10,
  size = "default",
  wrapperClassName,
  previewUrls = NO_PREVIEW_URLS,
  maxSizeKb,
}: FileUploaderProps) {
  const uploadId = useId();
  // Every accepted kind contributes to `accept`, the copy, and the icon
  // fallback, so passing several is not silently narrowed to the first.
  const fileTypes = Array.isArray(fileType) ? fileType : [fileType];
  const primaryFileType = fileTypes[0] ?? FileType.IMAGE;
  const configs = fileTypes.map((kind) => FILE_CONFIG[kind]);

  const finalLabel = label ?? configs.map((item) => item.label).join(" / ");
  const finalDescription =
    description ?? configs.map((item) => item.description).join(" · ");
  const finalAccept =
    acceptTypes ?? configs.map((item) => item.accept).join(",");
  // A custom accept list replaces the copy's nouns too: a document-icon kind
  // borrowing `.xlsx,.csv` must not read "Upload PDF".
  const uploadNoun =
    acceptNoun(acceptTypes) ?? configs.map((item) => item.upload).join(" / ");
  // The largest cap among the accepted kinds; the server enforces the real one
  // per upload type, this only spares the user a full upload before a 422.
  const sizeLimitKb =
    maxSizeKb ??
    Math.max(...fileTypes.map((kind) => MAX_SIZE_KB_BY_FILE_TYPE[kind]));

  const [pending, setPending] = useState<PendingUpload[]>([]);
  // Preview URL + name for `file_token`s uploaded in this session.
  const [meta, setMeta] = useState<Record<string, UploadedFile>>({});
  // Sizes fetched (via HEAD) for existing files that only arrive as a URL.
  const [remoteSizes, setRemoteSizes] = useState<Record<string, number>>({});
  const fetchedSizesRef = useRef<Set<string>>(new Set());

  const committed: string[] = toCommittedList(value, multiple);
  const committedKey = committed.join("|");

  // Read through a ref, not a dependency. Call sites build this map inline from
  // page props, so its identity changes on every render — listing it re-ran the
  // probe effect every time, which is precisely what keying on `committedKey`
  // below was meant to stop. The map is only ever read for a reference the
  // effect is about to probe for the first time, so the latest value is always
  // the right one.
  const previewUrlsRef = useRef(previewUrls);
  previewUrlsRef.current = previewUrls;

  // Existing (edit-mode) references carry no size, so probe each once with a
  // HEAD request and read `Content-Length`. Best-effort: silently skipped when
  // the header isn't exposed (e.g. a cross-origin CDN).
  //
  // Keyed by `committedKey` rather than `committed`: the array is rebuilt every
  // render, so listing it ran this effect on every render (harmless only
  // because `fetchedSizesRef` de-duplicates, but the dep array was dead).
  // `meta` is read without being a dependency — it only gains entries for
  // tokens uploaded in this session, and those are never probed.
  // biome-ignore lint/correctness/useExhaustiveDependencies: keyed by content, see above
  useEffect(() => {
    for (const entry of committed) {
      if (
        meta[entry] ||
        fetchedSizesRef.current.has(entry) ||
        !isStoredReference(entry)
      ) {
        continue;
      }
      fetchedSizesRef.current.add(entry);
      const probeUrl = resolveUrl(entry, previewUrlsRef.current);
      if (!probeUrl) {
        continue;
      }
      fetch(probeUrl, { method: "HEAD" })
        .then((response) => {
          const length = response.headers.get("Content-Length");
          if (length) {
            setRemoteSizes((prev) => ({ ...prev, [entry]: Number(length) }));
          }
        })
        .catch(() => undefined);
    }
  }, [committedKey]);

  // Refs keep the async upload callbacks reading the latest props without
  // re-subscribing.
  const valueRef = useRef(value);
  valueRef.current = value;
  const onChangeRef = useRef(onChange);
  onChangeRef.current = onChange;
  const idRef = useRef(0);

  // Tokens accumulated by uploads that have finished but whose `onChange` has
  // not yet come back round as a new `value` prop.
  //
  // `valueRef` is only as fresh as the last completed RENDER, and two uploads
  // finishing in the same tick both read the pre-render value — so the second
  // overwrote the first and a file the user watched succeed silently vanished.
  const pendingTokensRef = useRef<string[]>([]);

  const appendToken = useCallback(
    (token: string) => {
      if (!multiple) {
        onChangeRef.current(token);

        return;
      }

      // Deliberately the REF, not the render-time `committed` in the outer
      // scope: this runs after an upload settles, which may be several ticks
      // after the render that produced that value.
      const committedNow = Array.isArray(valueRef.current)
        ? valueRef.current
        : [];

      // Anything already committed by a render clears the pending list.
      pendingTokensRef.current = pendingTokensRef.current.filter(
        (queued) => !committedNow.includes(queued)
      );
      pendingTokensRef.current.push(token);

      onChangeRef.current(
        [...committedNow, ...pendingTokensRef.current].slice(0, maxFiles)
      );
    },
    [multiple, maxFiles]
  );

  const startUpload = useCallback(
    async (file: File) => {
      idRef.current += 1;
      const id = `pending-${idRef.current}`;
      const controller = new AbortController();
      const previewUrl = URL.createObjectURL(file);

      setPending((prev) => [
        ...prev,
        {
          controller,
          id,
          name: file.name,
          previewUrl,
          size: file.size,
          status: "uploading",
        },
      ]);

      const onProgress = (percent: number) =>
        setPending((prev) =>
          prev.map((item) =>
            item.id === id ? { ...item, progress: percent } : item
          )
        );

      try {
        // Deliberately not `toast.promise`: these uploads are cancellable, and a
        // promise toast would flash "failed" on an abort. The inline pending
        // card is the progress affordance here; this toast is the backstop.
        const result = await uploadTemporaryFile(
          file,
          uploadType,
          controller.signal,
          onProgress
        );
        setMeta((prev) => ({ ...prev, [result.file_token]: result }));
        appendToken(result.file_token);
        setPending((prev) => prev.filter((item) => item.id !== id));
        URL.revokeObjectURL(previewUrl);
      } catch (uploadError) {
        if (
          uploadError instanceof DOMException &&
          uploadError.name === "AbortError"
        ) {
          URL.revokeObjectURL(previewUrl);
          return;
        }
        const message =
          uploadError instanceof Error ? uploadError.message : "Upload failed";
        // The blob is no longer needed: an error card shows an icon, not the
        // preview, so holding the object URL open would just leak it.
        URL.revokeObjectURL(previewUrl);
        setPending((prev) =>
          prev.map((item) =>
            item.id === id ? { ...item, error: message, status: "error" } : item
          )
        );
        toast.error(message);
      }
    },
    [uploadType, appendToken]
  );

  const addFiles = useCallback(
    (list: FileList | null) => {
      if (!list || list.length === 0) {
        return;
      }
      const withinSize = rejectOversize(Array.from(list), sizeLimitKb);

      if (withinSize.length === 0) {
        return;
      }

      if (multiple) {
        const remaining = Math.max(
          maxFiles - committed.length - pending.length,
          0
        );
        if (withinSize.length > remaining) {
          // Silently dropping them leaves the user believing they attached more
          // than they did.
          toast.warning(
            `Only ${remaining} more file${remaining === 1 ? "" : "s"} can be added (limit ${maxFiles}).`
          );
        }
        for (const file of withinSize.slice(0, remaining)) {
          startUpload(file);
        }
      } else {
        startUpload(withinSize[0]);
      }
    },
    [
      multiple,
      maxFiles,
      committed.length,
      pending.length,
      startUpload,
      sizeLimitKb,
    ]
  );

  // Uploads in flight when the form unmounts would otherwise leak their blob
  // URLs, and keep uploading a file nobody is waiting for.
  const pendingRef = useRef<PendingUpload[]>([]);
  pendingRef.current = pending;

  useEffect(
    () => () => {
      for (const item of pendingRef.current) {
        item.controller.abort();
        URL.revokeObjectURL(item.previewUrl);
      }
    },
    []
  );

  const removePending = useCallback((id: string) => {
    setPending((prev) => {
      const target = prev.find((item) => item.id === id);
      if (target) {
        target.controller.abort();
        URL.revokeObjectURL(target.previewUrl);
      }
      return prev.filter((item) => item.id !== id);
    });
  }, []);

  const removeCommitted = useCallback(
    (index: number) => {
      if (multiple) {
        onChange(committed.filter((_, i) => i !== index));
      } else {
        onChange(null);
      }
    },
    [multiple, committed, onChange]
  );

  // A rejected upload leaves the field empty, so the form would only say "required" and hide why.
  const uploadFailure =
    committed.length === 0
      ? pending.find((item) => item.status === "error")?.error
      : undefined;
  const error = uploadFailure ?? formError;

  const committedItems: DisplayItem[] = committed.map((entry, index) => {
    const uploaded = meta[entry];
    const name = uploaded?.filename ?? getFileName(entry);
    const url =
      uploaded?.url ??
      (isStoredReference(entry) ? resolveUrl(entry, previewUrls) : "");
    const kind = detectKind(name, primaryFileType);
    const itemLabel = typeLabel(name, kind);
    // Prefer the exact stored size (session uploads); otherwise the size probed
    // from the file's URL (existing files). Fall back to just the label.
    const bytes = uploaded?.size ?? remoteSizes[entry];
    const itemDescription =
      bytes === undefined ? itemLabel : `${itemLabel} · ${formatBytes(bytes)}`;
    return {
      description: itemDescription,
      key: entry,
      kind,
      name,
      onRemove: () => removeCommitted(index),
      status: "done",
      url,
    };
  });

  const pendingItems: DisplayItem[] = pending.map((item) => ({
    description:
      item.status === "error"
        ? (item.error ?? "Upload failed")
        : `${item.progress === undefined ? "Uploading…" : `Uploading ${item.progress}%`} · ${formatBytes(item.size)}`,
    key: item.id,
    kind: detectKind(item.name, primaryFileType),
    name: item.name,
    onRemove: () => removePending(item.id),
    status: item.status,
    url: item.previewUrl,
  }));

  const items = [...committedItems, ...pendingItems];
  const slotsUsed = committed.length + pending.length;
  const canAddMore = multiple ? slotsUsed < maxFiles : slotsUsed === 0;

  let body: ReactNode;
  if (multiple) {
    body = (
      <div className="space-y-3">
        {items.length > 0 && (
          <AttachmentGroup>
            {items.map((item) => (
              <AttachmentCard item={item} key={item.key} size={size} />
            ))}
          </AttachmentGroup>
        )}
        {canAddMore && (
          <Dropzone
            accept={finalAccept}
            compact={items.length > 0}
            describedBy={fieldDescribedBy({
              error,
              id: `${uploadId}-upload`,
            })}
            id={`${uploadId}-upload`}
            invalid={Boolean(error)}
            multiple
            onFiles={addFiles}
            primary={
              items.length > 0 ? "Add more files" : `Upload ${uploadNoun} files`
            }
            secondary={`${finalDescription} · up to ${maxFiles} files`}
          />
        )}
      </div>
    );
  } else if (items.length > 0) {
    body = (
      <AttachmentCard
        className="w-full"
        item={items[0]}
        key={items[0].key}
        size={size}
      />
    );
  } else {
    body = (
      <Dropzone
        accept={finalAccept}
        compact={false}
        describedBy={fieldDescribedBy({ error, id: `${uploadId}-upload` })}
        id={`${uploadId}-upload`}
        invalid={Boolean(error)}
        multiple={false}
        onFiles={addFiles}
        primary={`Upload ${uploadNoun}`}
        secondary={finalDescription}
      />
    );
  }

  return (
    <XField
      className={wrapperClassName}
      error={error}
      htmlFor={`${uploadId}-upload`}
      label={finalLabel}
      required={required}
    >
      {body}
    </XField>
  );
}

/**
 * Memoised: re-rendering this rebuilds every attachment card and re-runs the
 * committed/pending merge. Its wrapper's callbacks are stable via `useXField`,
 * so it now only re-renders when the value, error or preview map actually
 * change — not on every keystroke elsewhere in the form.
 */
export const XFileUploader = memo(XFileUploaderImpl);
