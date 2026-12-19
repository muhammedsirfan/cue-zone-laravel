import { cn } from "cn";
import { type Tag, TagInput } from "emblor";
import {
  type Dispatch,
  type SetStateAction,
  type UIEvent,
  useMemo,
  useRef,
  useState,
} from "react";
import { useDebounce } from "use-debounce";
import { Button } from "@/components/shadcn/ui/button";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { type AsyncLoader, useAsyncOptions } from "./use-async-options";
import {
  fieldDescribedBy,
  fieldSurface,
  fieldSurfaceInvalid,
  fieldSurfaceRings,
  XField,
} from "./x-field";

/**
 * `params.signal` is aborted when a newer request supersedes this one or the
 * input unmounts. Forwarding it to `fetch` is optional — a loader that ignores
 * it simply has its late response discarded instead of cancelled.
 */
export type TagsLoader = AsyncLoader<string>;

export type XTagsProps = {
  label?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  value: string[];
  onChange: (value: string[]) => void;
  placeholder?: string;
  description?: string;
  maxTags?: number;
  allowDuplicates?: boolean;
  /** Static autocomplete suggestions. */
  options?: string[];
  /** Async suggestions with search + pagination; overrides `options`. */
  onLoad?: TagsLoader;
  /** Convenience: fetch suggestions from a URL as `?q=<query>&page=<page>`. */
  url?: string;
  /** Map raw API rows to suggestion strings (for `url` mode). */
  // biome-ignore lint/suspicious/noExplicitAny: raw API rows are caller-shaped
  transform?: (rows: any[]) => string[];
  /** Shown when an async load fails and the error carries no message. */
  loadErrorMessage?: string;
  /** Label on the button that re-runs a failed load. */
  retryLabel?: string;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

const SCROLL_THRESHOLD = 48;
const BLUR_CLOSE_DELAY = 150;

function toSuggestion(row: unknown): string {
  if (row === null || typeof row !== "object") {
    return String(row);
  }

  const record = row as Record<string, unknown>;

  return String(
    record.name ?? record.label ?? record.text ?? record.value ?? record.id
  );
}

/**
 * Standalone controlled tag input (emblor chips + free-form entry) with an
 * autocomplete overlay that accepts static `options`, or async `url`/`onLoad`
 * with search + infinite-scroll pagination. Value is the list of tag texts.
 */
export function XTags(props: XTagsProps) {
  const {
    label,
    description,
    required,
    error,
    disabled,
    value = [],
    onChange,
    placeholder = "Add a tag…",
    maxTags,
    allowDuplicates = false,
    options,
    onLoad,
    url,
    transform,
    loadErrorMessage = "Could not load suggestions.",
    retryLabel = "Retry",
    id,
    className,
    wrapperClassName,
  } = props;

  const [activeTagIndex, setActiveTagIndex] = useState<number | null>(null);
  const [query, setQuery] = useState("");
  const [debouncedQuery] = useDebounce(query, 300);
  const [open, setOpen] = useState(false);
  const blurTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const isAsync = Boolean(url || onLoad);

  // Held in refs so an inline `onLoad`/`transform` (a new function identity on
  // every parent render, which inside an `XForm` means every keystroke in any
  // field) cannot rebuild `loader` and refire the load effect. Depending on
  // them directly refetched — and reset pagination to page 1 — while the
  // suggestion overlay was open.
  const onLoadRef = useRef(onLoad);
  const transformRef = useRef(transform);
  onLoadRef.current = onLoad;
  transformRef.current = transform;

  const loader = useMemo<TagsLoader | null>(() => {
    if (!isAsync) {
      return null;
    }
    return async ({ query: search, page: pageNumber, signal }) => {
      if (onLoadRef.current) {
        return onLoadRef.current({ page: pageNumber, query: search, signal });
      }
      const response = await fetch(
        `${url}?q=${encodeURIComponent(search)}&page=${pageNumber}`,
        { headers: { Accept: "application/json" }, signal }
      );
      if (!response.ok) {
        // Without this a 500's HTML body would parse-fail into a generic
        // "Unexpected token" instead of naming the status the server sent.
        throw new Error(`Could not load suggestions (${response.status}).`);
      }
      const json = await response.json();
      const rows = Array.isArray(json) ? json : (json.data ?? []);
      const transformRows = transformRef.current;
      const items: string[] = transformRows
        ? transformRows(rows)
        : rows.map(toSuggestion);
      const more = Array.isArray(json)
        ? false
        : Boolean(
            json.next_page_url ??
              (json.meta && json.meta.current_page < json.meta.last_page)
          );
      return { hasMore: more, options: items };
    };
  }, [isAsync, url]);

  const {
    error: loadError,
    hasMore,
    loadMore,
    loading,
    options: asyncOptions,
    retry,
  } = useAsyncOptions<string>({
    fallbackErrorMessage: loadErrorMessage,
    loader,
    open,
    query: debouncedQuery,
  });

  const suggestions = useMemo(() => {
    const source = isAsync ? asyncOptions : (options ?? []);
    const filtered = isAsync
      ? source
      : source.filter((option) =>
          option.toLowerCase().includes(query.toLowerCase())
        );
    return filtered.filter((option) => !value.includes(option));
  }, [isAsync, asyncOptions, options, query, value]);

  const onScroll = (event: UIEvent<HTMLDivElement>) => {
    if (!hasMore) {
      return;
    }
    const el = event.currentTarget;
    if (el.scrollHeight - el.scrollTop - el.clientHeight < SCROLL_THRESHOLD) {
      loadMore();
    }
  };

  const addTag = (text: string) => {
    const trimmed = text.trim();
    if (!trimmed || (maxTags && value.length >= maxTags)) {
      return;
    }
    if (!allowDuplicates && value.includes(trimmed)) {
      return;
    }
    onChange([...value, trimmed]);
  };

  const tags: Tag[] = value.map((text, index) => ({
    id: `${id ?? "tag"}-${index}-${text}`,
    text,
  }));

  const setTags: Dispatch<SetStateAction<Tag[]>> = (action) => {
    const next = typeof action === "function" ? action(tags) : action;
    onChange(next.map((item) => item.text));
  };

  const showOverlay =
    open && (loading || suggestions.length > 0 || Boolean(loadError));

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
    >
      <div className="relative">
        <TagInput
          activeTagIndex={activeTagIndex}
          allowDuplicates={allowDuplicates}
          disabled={disabled}
          inlineTags
          inputProps={{
            "aria-describedby": fieldDescribedBy({ description, error, id }),
            "aria-invalid": Boolean(error),
            "aria-required": required || undefined,
            id,
          }}
          maxTags={maxTags}
          onBlur={() => {
            blurTimer.current = setTimeout(
              () => setOpen(false),
              BLUR_CLOSE_DELAY
            );
          }}
          onFocus={() => setOpen(true)}
          onInputChange={setQuery}
          placeholder={placeholder}
          setActiveTagIndex={setActiveTagIndex}
          setTags={setTags}
          styleClasses={{
            inlineTagsContainer: cn(
              fieldSurface,
              fieldSurfaceRings,
              "min-h-7 w-full border p-1 transition-[color,box-shadow]",
              error && fieldSurfaceInvalid,
              className
            ),
            input:
              "h-6 w-fit border-0! bg-transparent px-1 shadow-none! outline-none focus-visible:ring-0! placeholder:text-xs text-xs",
            tag: {
              body: "gap-1 rounded-sm bg-secondary py-0.5 pe-1 ps-2 text-secondary-foreground text-xs",
              closeButton: "text-muted-foreground hover:text-destructive",
            },
          }}
          tags={tags}
        />

        {showOverlay && (
          <div className="bg-popover absolute top-full z-50 mt-1 w-full rounded-md border shadow-md">
            <div className="max-h-60 overflow-y-auto p-1" onScroll={onScroll}>
              {suggestions.map((suggestion) => (
                <button
                  className="hover:bg-accent hover:text-accent-foreground flex w-full cursor-pointer items-center rounded-sm px-2 py-1.5 text-start"
                  key={suggestion}
                  onMouseDown={(event) => {
                    event.preventDefault();
                    if (blurTimer.current !== null) {
                      clearTimeout(blurTimer.current);
                    }
                    addTag(suggestion);
                  }}
                  type="button"
                >
                  {suggestion}
                </button>
              ))}
              {loadError && !loading && (
                <div
                  className="flex flex-col items-center gap-2 p-3 text-center"
                  role="alert"
                >
                  <span className="text-destructive text-xs">{loadError}</span>
                  <Button
                    // Same guard the suggestion buttons use: a plain click
                    // blurs the input first, which schedules the overlay to
                    // close before the retry ever fires.
                    onMouseDown={(event) => {
                      event.preventDefault();
                      if (blurTimer.current !== null) {
                        clearTimeout(blurTimer.current);
                      }
                      retry();
                    }}
                    size="sm"
                    type="button"
                    variant="outline"
                  >
                    {retryLabel}
                  </Button>
                </div>
              )}
              {loading && (
                <div className="text-muted-foreground flex items-center justify-center gap-2 p-2">
                  <Spinner />
                  Loading…
                </div>
              )}
            </div>
          </div>
        )}
      </div>
    </XField>
  );
}
