import { cn } from "cn";
import { CircleAlert } from "lucide-react";
import { useXForm } from "../use-x-form";
import { revealControl } from "../use-x-form-core";

type XFormErrorSummaryProps = {
  /** Heading above the list. `{count}` is replaced with the error count. */
  title?: string;
  /**
   * Prettier names than the raw field paths, keyed by field name, e.g.
   * `{ "bottles.0.name": "First bottle's name" }`. Anything unlisted falls back
   * to a humanised form of the path.
   */
  labels?: Record<string, string>;
  className?: string;
};

const PATH_SEPARATOR = /[._]/gu;
const ARRAY_INDEX = /^\d+$/u;

/**
 * "bottles.0.name" -> "Bottles 1 name". Indices are shown one-based because the
 * summary is read by whoever filled the form in, not by whoever wrote the loop.
 */
function humanise(name: string): string {
  const words = name.split(PATH_SEPARATOR).map((part) => {
    if (ARRAY_INDEX.test(part)) {
      return String(Number(part) + 1);
    }
    return part;
  });

  const [first, ...rest] = words;
  return [first.charAt(0).toUpperCase() + first.slice(1), ...rest].join(" ");
}

/**
 * Lists every current validation error with a link to the offending field.
 *
 * `scrollToFirstError` on the form already moves focus to the first invalid
 * control on a failed submit, but that gives no sense of how many problems
 * there are or where. On a long form that is the difference between fixing one
 * error at a time and seeing the whole set. Renders nothing when the form is
 * valid, so it can sit unconditionally at the top of a form.
 *
 * Place it inside the form's grid with `className="col-span-full"`.
 */
export function XFormErrorSummary({
  title = "{count} problems need your attention",
  labels,
  className,
}: XFormErrorSummaryProps) {
  const form = useXForm();
  const entries = Object.entries(form.errors).filter(([, message]) =>
    Boolean(message)
  );

  if (entries.length === 0) {
    return null;
  }

  const heading = title.replace("{count}", String(entries.length));

  return (
    <div
      // `alert` rather than `status`: this appears in response to the user's
      // own submit and should interrupt, not wait for a pause in speech.
      className={cn(
        "border-destructive/50 bg-destructive/5 col-span-full rounded-md border p-4",
        className
      )}
      role="alert"
    >
      <p className="text-destructive flex items-center gap-2 text-sm font-medium">
        <CircleAlert className="size-4 shrink-0" />
        {heading}
      </p>
      <ul className="ms-6 mt-2 list-disc space-y-1">
        {entries.map(([name, message]) => (
          <li className="text-sm" key={name}>
            {/* An anchor, so the browser's own in-page navigation moves focus
                to the control `XField` labelled with this id. */}
            <a
              className="underline underline-offset-2 hover:no-underline"
              href={`#${name}`}
              onClick={(event) => {
                // Fall back to a manual focus: a control that is not natively
                // focusable (a popover trigger rendered as a div) is skipped by
                // fragment navigation alone.
                // biome-ignore lint/style/useDomQuerySelector: a field name such as `items.0.name` is not a valid selector
                const target = document.getElementById(name);
                if (target) {
                  event.preventDefault();
                  revealControl(target);
                }
              }}
            >
              {labels?.[name] ?? humanise(name)}
            </a>
            : {message}
          </li>
        ))}
      </ul>
    </div>
  );
}
