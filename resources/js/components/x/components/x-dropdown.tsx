import { cn } from "cn";
import { Check, ChevronsUpDown, Plus, X } from "lucide-react";
import {
  memo,
  type ReactNode,
  type UIEvent,
  useCallback,
  useEffect,
  useId,
  useMemo,
  useRef,
  useState,
} from "react";
import { useDebounce } from "use-debounce";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button, buttonVariants } from "@/components/shadcn/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/shadcn/ui/command";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { Spinner } from "@/components/shadcn/ui/spinner";
import {
  type AsyncLoader,
  type AsyncLoadResult,
  useAsyncOptions,
} from "./use-async-options";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

export type DropdownValue = string | number;

export type DropdownOption<T extends DropdownValue = DropdownValue> = {
  value: T;
  label: string;
  icon?: ReactNode;
  /** Arbitrary extra data available to `renderOption`. */
  // biome-ignore lint/suspicious/noExplicitAny: caller-defined option payload
  [key: string]: any;
};

export type DropdownLoadResult<T extends DropdownValue = DropdownValue> =
  AsyncLoadResult<DropdownOption<T>>;

/**
 * `params.signal` is aborted when a newer request supersedes this one or the
 * dropdown unmounts. Forwarding it to `fetch` is optional — a loader that
 * ignores it simply has its late response discarded instead of cancelled.
 */
export type DropdownLoader<T extends DropdownValue = DropdownValue> =
  AsyncLoader<DropdownOption<T>>;

type XDropdownBaseProps<T extends DropdownValue> = {
  /** Static options (client-side filtered by the search box). */
  options?: DropdownOption<T>[];
  /**
   * Labels to seed for already-selected values so the trigger shows them before
   * async options load (e.g. on an edit form). Only needed when `value` differs
   * from its label; pass the currently-selected `{ value, label }`.
   */
  initialOptions?: DropdownOption<T>[];
  /** Async loader with search + pagination; overrides `options`. */
  onLoad?: DropdownLoader<T>;
  /** Convenience: fetch options from a URL as `?q=<query>&page=<page>`. */
  url?: string;
  /** Map raw API rows to options (for `url` mode). */
  // biome-ignore lint/suspicious/noExplicitAny: raw API rows are caller-shaped
  transform?: (rows: any[]) => DropdownOption<T>[];
  /** Custom row renderer; defaults to icon + label. */
  renderOption?: (option: DropdownOption<T>) => ReactNode;
  label?: string;
  /** Accessible name when there is no visible label, as in a table cell. */
  ariaLabel?: string;
  description?: string;
  required?: boolean;
  error?: string;
  id?: string;
  disabled?: boolean;
  placeholder?: string;
  searchPlaceholder?: string;
  emptyMessage?: string;
  /**
   * Offer an "Add <query>" row when the search matches nothing, so a value can
   * be introduced without leaving the form. Receives the typed text and returns
   * the option to select — persist it server-side here if it needs to outlive
   * the form, or just mint one locally.
   */
  onCreate?: (label: string) => DropdownOption<T> | Promise<DropdownOption<T>>;
  /** Label for the create row. `{query}` is replaced with the typed text. */
  createLabel?: string;
  /**
   * Show an explicit clear button on a single select. Without it the only way
   * to deselect is to reopen the list and click the selected row again.
   */
  clearable?: boolean;
  /** Accessible name for the clear button. */
  clearLabel?: string;
  /** Shown when an async load fails and the error carries no message. */
  loadErrorMessage?: string;
  /** Label on the button that re-runs a failed load. */
  retryLabel?: string;
  className?: string;
  wrapperClassName?: string;
};

type XDropdownSingleProps<T extends DropdownValue> = XDropdownBaseProps<T> & {
  multiple?: false;
  value: T | null | undefined;
  onChange: (value: T | null) => void;
};

type XDropdownMultipleProps<T extends DropdownValue> = XDropdownBaseProps<T> & {
  multiple: true;
  value: T[] | null | undefined;
  onChange: (value: T[]) => void;
};

export type XDropdownProps<T extends DropdownValue = DropdownValue> =
  | XDropdownSingleProps<T>
  | XDropdownMultipleProps<T>;

const SCROLL_THRESHOLD = 48;

/**
 * Shared empty default. `options = []` in the destructure would allocate a new
 * array every render, so the `displayOptions` memo below could never hold.
 */
const NO_OPTIONS: DropdownOption<DropdownValue>[] = [];

function toDropdownOption<T extends DropdownValue>(
  row: unknown
): DropdownOption<T> {
  if (row === null || typeof row !== "object") {
    return { label: String(row), value: row as T };
  }

  const record = row as Record<string, unknown>;

  return {
    label: String(record.name ?? record.label ?? record.id),
    value: (record.id ?? record.value) as T,
  };
}

/**
 * Appends the search params to `url`, which may already carry a query string
 * (`/x?a=b`) — pasting them on after a `?` would truncate the caller's. A
 * relative `url` stays relative so a base-path deployment keeps working.
 */
function searchUrl(url: string, search: string, pageNumber: number): string {
  const target = new URL(url, window.location.origin);
  target.searchParams.set("q", search);
  target.searchParams.set("page", String(pageNumber));

  return url.startsWith("http")
    ? target.toString()
    : `${target.pathname}${target.search}`;
}

/**
 * Unified searchable dropdown: single or multi select, static `options` or async
 * `onLoad`/`url` with infinite-scroll pagination, and custom option rendering.
 */
function XDropdownImpl<T extends DropdownValue = DropdownValue>(
  props: XDropdownProps<T>
) {
  const {
    options: staticOptions = NO_OPTIONS as DropdownOption<T>[],
    initialOptions,
    onLoad,
    url,
    transform,
    renderOption,
    label,
    ariaLabel,
    description,
    required,
    error,
    disabled,
    id,
    placeholder = "Select…",
    searchPlaceholder = "Search…",
    emptyMessage = "No results found.",
    onCreate,
    createLabel = 'Add "{query}"',
    clearable = false,
    clearLabel = "Clear selection",
    loadErrorMessage = "Could not load options.",
    retryLabel = "Retry",
    className,
    wrapperClassName,
  } = props;

  const generatedId = useId();
  const controlId = id ?? generatedId;

  const isAsync = Boolean(onLoad || url);

  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const [debouncedQuery] = useDebounce(query, 350);
  // Remembers labels for every option we've seen so selected chips render even
  // when the option isn't in the current page.
  const [labelCache, setLabelCache] = useState<Map<T, DropdownOption<T>>>(
    new Map()
  );

  const rememberOptions = useCallback((items: DropdownOption<T>[]) => {
    if (items.length === 0) {
      return;
    }
    setLabelCache((previous) => {
      let changed = false;
      const next = new Map(previous);
      for (const option of items) {
        const existing = next.get(option.value);
        if (!existing || existing.label !== option.label) {
          next.set(option.value, option);
          changed = true;
        }
      }
      // Return the same reference when nothing changed so this state update is a
      // no-op — otherwise a fresh `Map` re-triggers the effect below and loops.
      return changed ? next : previous;
    });
  }, []);

  useEffect(() => {
    rememberOptions(staticOptions);
  }, [staticOptions, rememberOptions]);

  // Seed labels for preselected values so an edit form shows them before the
  // async options load.
  useEffect(() => {
    if (initialOptions) {
      rememberOptions(initialOptions);
    }
  }, [initialOptions, rememberOptions]);

  // Keep the latest `onLoad`/`transform` in refs so the loader below stays
  // referentially stable even when callers pass them inline (a new function
  // every render). Depending on them directly would rebuild `loader`/`load`
  // each render and make the load effect refetch in a loop while open.
  const onLoadRef = useRef(onLoad);
  const transformRef = useRef(transform);
  onLoadRef.current = onLoad;
  transformRef.current = transform;

  // Build the effective loader (explicit `onLoad`, or one derived from `url`).
  const loader = useMemo<DropdownLoader<T> | null>(() => {
    if (!isAsync) {
      return null;
    }
    return async ({ query: search, page: pageNumber, signal }) => {
      if (onLoadRef.current) {
        return onLoadRef.current({ page: pageNumber, query: search, signal });
      }
      const response = await fetch(searchUrl(url ?? "", search, pageNumber), {
        headers: { Accept: "application/json" },
        signal,
      });
      if (!response.ok) {
        // Without this a 500's HTML body would parse-fail into a generic
        // "Unexpected token" instead of naming the status the server sent.
        throw new Error(`Could not load options (${response.status}).`);
      }
      const json = await response.json();
      const rows = Array.isArray(json) ? json : (json.data ?? []);
      const transformRows = transformRef.current;
      const options: DropdownOption<T>[] = transformRows
        ? transformRows(rows)
        : rows.map((row: unknown) => toDropdownOption<T>(row));
      const more = Array.isArray(json)
        ? false
        : Boolean(
            json.next_page_url ??
              (json.meta && json.meta.current_page < json.meta.last_page)
          );
      return { hasMore: more, options };
    };
  }, [isAsync, url]);

  // Owns request ordering, cancellation, pagination and the error state — see
  // `use-async-options.ts` for why that lives in one place rather than here.
  const {
    error: loadError,
    hasMore,
    loadMore,
    loading,
    options: asyncOptions,
    retry,
  } = useAsyncOptions<DropdownOption<T>>({
    fallbackErrorMessage: loadErrorMessage,
    loader,
    onLoaded: rememberOptions,
    open,
    query: debouncedQuery,
  });

  const onScroll = (event: UIEvent<HTMLDivElement>) => {
    if (!hasMore) {
      return;
    }
    const el = event.currentTarget;
    if (el.scrollHeight - el.scrollTop - el.clientHeight < SCROLL_THRESHOLD) {
      loadMore();
    }
  };

  const displayOptions = useMemo(() => {
    if (isAsync) {
      return asyncOptions;
    }
    if (!query) {
      return staticOptions;
    }
    const needle = query.toLowerCase();
    return staticOptions.filter((option) =>
      option.label.toLowerCase().includes(needle)
    );
  }, [isAsync, asyncOptions, staticOptions, query]);

  const selectedValues: T[] = useMemo(() => {
    if (props.multiple) {
      return Array.isArray(props.value) ? props.value : [];
    }
    // An empty string is "nothing selected", not a selection of "". Form
    // defaults are commonly `field: ""`, and treating that as a value made the
    // trigger render an empty label instead of the placeholder.
    if (
      props.value === null ||
      props.value === undefined ||
      props.value === ""
    ) {
      return [];
    }

    return [props.value];
  }, [props.multiple, props.value]);

  const isSelected = (optionValue: T) => selectedValues.includes(optionValue);

  const toggle = (optionValue: T) => {
    if (props.multiple) {
      const next = isSelected(optionValue)
        ? selectedValues.filter((item) => item !== optionValue)
        : [...selectedValues, optionValue];
      props.onChange(next);
      return;
    }
    props.onChange(isSelected(optionValue) ? null : optionValue);
    setOpen(false);
    setQuery("");
  };

  const [creating, setCreating] = useState(false);

  const trimmedQuery = query.trim();
  // Only offer to create something that does not already exist, and never from
  // an empty box.
  const canCreate =
    Boolean(onCreate) &&
    trimmedQuery.length > 0 &&
    !displayOptions.some(
      (option) => option.label.toLowerCase() === trimmedQuery.toLowerCase()
    );

  const handleCreate = async () => {
    if (!onCreate) {
      return;
    }
    setCreating(true);
    try {
      const created = await onCreate(trimmedQuery);
      rememberOptions([created]);
      toggle(created.value);
      setQuery("");
    } finally {
      setCreating(false);
    }
  };

  const showClear =
    clearable && !props.multiple && selectedValues.length > 0 && !disabled;

  const renderTrigger = () => {
    if (selectedValues.length === 0) {
      return <span className="text-muted-foreground">{placeholder}</span>;
    }
    if (!props.multiple) {
      // Fall back to the raw value when its label hasn't loaded yet (async
      // `url`/`onLoad` options), so an edit shows the current selection instead
      // of the placeholder before the dropdown is first opened.
      const [selected] = selectedValues;
      return labelCache.get(selected)?.label ?? String(selected);
    }
    return (
      <span className="flex flex-wrap gap-1">
        {selectedValues.map((selected) => (
          <Badge className="gap-1" key={String(selected)} variant="secondary">
            {labelCache.get(selected)?.label ?? String(selected)}
            <button
              aria-label="Remove"
              className="hover:text-destructive rounded-sm"
              onClick={(event) => {
                event.stopPropagation();
                (props.onChange as (value: T[]) => void)(
                  selectedValues.filter((item) => item !== selected)
                );
              }}
              type="button"
            >
              <X className="size-3" />
            </button>
          </Badge>
        ))}
      </span>
    );
  };

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={controlId}
      label={label}
      required={required}
    >
      <Popover onOpenChange={setOpen} open={open}>
        <div className="relative">
          <PopoverTrigger
            aria-describedby={fieldDescribedBy({
              description,
              error,
              id: controlId,
            })}
            aria-expanded={open}
            aria-invalid={Boolean(error)}
            aria-label={props.multiple ? label : ariaLabel}
            aria-required={required || undefined}
            className={cn(
              // The multi-select trigger renders a div, so it takes the styling
              // the single-select one gets from `<Button variant="outline">`.
              props.multiple &&
                cn(
                  buttonVariants({ variant: "outline" }),
                  "data-disabled:pointer-events-none data-disabled:opacity-50"
                ),
              fieldSurface,
              "w-full justify-between font-normal",
              // Single select matches the default control height; multi grows
              // to fit wrapped badges but starts at the same height.
              props.multiple ? "h-auto min-h-8 py-1" : "h-8",
              className
            )}
            disabled={disabled}
            id={controlId}
            // Multi-select shows each value as a badge with its own remove
            // button, and a `<button>` may not contain a `<button>`: the HTML
            // parser unnests them, so the SSR markup and the client tree disagree
            // and hydration fails. Base UI's escape hatch is to render a
            // non-button element and let it supply the button semantics.
            nativeButton={!props.multiple}
            render={props.multiple ? <div /> : <Button variant="outline" />}
            role="combobox"
          >
            {renderTrigger()}
            <ChevronsUpDown className="ms-2 size-4 shrink-0 opacity-50" />
          </PopoverTrigger>
          {showClear && (
            /* Outside the trigger on purpose: the single-select trigger is a
             <button>, and a nested <button> is unnested by the HTML parser, so
             the SSR markup and the client tree disagree and hydration fails.
             Overlaying it as a sibling keeps real button semantics. */
            <button
              aria-label={clearLabel}
              className="text-muted-foreground absolute end-8 top-1/2 -translate-y-1/2 rounded-sm opacity-70 hover:opacity-100"
              onClick={() =>
                (props.onChange as (value: T | null) => void)(null)
              }
              type="button"
            >
              <X className="size-4" />
            </button>
          )}
        </div>

        <PopoverContent align="start" className="w-(--anchor-width) p-0">
          <Command shouldFilter={false}>
            <CommandInput
              onValueChange={setQuery}
              placeholder={searchPlaceholder}
              value={query}
            />
            <CommandList onScroll={onScroll}>
              {/* A failed load must not read as "nothing matched" — that sends
                  the user off rewording a search against a server that never
                  answered. */}
              {loadError && !loading && (
                <div
                  className="flex flex-col items-center gap-2 p-4 text-center"
                  role="alert"
                >
                  <span className="text-destructive text-sm">{loadError}</span>
                  <Button
                    onClick={retry}
                    size="sm"
                    type="button"
                    variant="outline"
                  >
                    {retryLabel}
                  </Button>
                </div>
              )}
              {!(loadError || loading) &&
                displayOptions.length === 0 &&
                !canCreate && <CommandEmpty>{emptyMessage}</CommandEmpty>}
              {canCreate && !loading && (
                <CommandGroup>
                  <CommandItem
                    className="cursor-pointer"
                    disabled={creating}
                    onSelect={handleCreate}
                    // cmdk keys items by value; without a distinct one the
                    // create row would collide with a same-named option.
                    value={`__create__${trimmedQuery}`}
                  >
                    {creating ? (
                      <Spinner className="me-2 size-4" />
                    ) : (
                      <Plus className="me-2 size-4" />
                    )}
                    {createLabel.replace("{query}", trimmedQuery)}
                  </CommandItem>
                </CommandGroup>
              )}
              <CommandGroup>
                {displayOptions.map((option) => (
                  <CommandItem
                    className="cursor-pointer"
                    key={String(option.value)}
                    onSelect={() => toggle(option.value)}
                    value={String(option.value)}
                  >
                    <Check
                      className={cn(
                        "me-2 size-4",
                        isSelected(option.value) ? "opacity-100" : "opacity-0"
                      )}
                    />
                    {renderOption ? (
                      renderOption(option)
                    ) : (
                      <>
                        {option.icon && (
                          <span className="me-2 shrink-0">{option.icon}</span>
                        )}
                        <span className="flex-1 truncate">{option.label}</span>
                      </>
                    )}
                  </CommandItem>
                ))}
              </CommandGroup>
              {loading && (
                <div className="text-muted-foreground flex items-center justify-center gap-2 p-2 text-sm">
                  <Spinner />
                  Loading…
                </div>
              )}
            </CommandList>
          </Command>
        </PopoverContent>
      </Popover>
    </XField>
  );
}

/**
 * Memoised because this is the heaviest control in the library (Popover +
 * Command + cmdk) and, with no lighter select alternative, it is what every
 * enum field on every page renders. `useXField` hands its wrapper stable
 * callbacks, so the props below only change when the field genuinely does.
 *
 * Caveat: an inline `options={[...]}` at the call site allocates a new array
 * every render and defeats this. Hoist option arrays to module constants.
 *
 * The cast preserves the generic signature, which `memo` would otherwise erase.
 */
export const XDropdown = memo(XDropdownImpl) as typeof XDropdownImpl;
