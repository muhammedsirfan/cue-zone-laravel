import { cn } from "cn";
import { Check } from "lucide-react";
import { createContext, type ReactNode, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { useXForm } from "./use-x-form";
import type { XFormLabels } from "./use-x-form-labels";

export type XFormActionsProps = {
  labels: XFormLabels;
  submitLabel?: string;
  /** Ties Submit to a form it is not nested in (the page header). */
  formId?: string;
  showReset?: boolean;
  /** Extra buttons rendered before Reset and Submit (e.g. Cancel, Save & New). */
  children?: ReactNode;
  className?: string;
};

// flex-auto, not flex-1: a zero basis splits the row evenly, which clips a long
// label such as "Create attribute" beside a short "Reset".
const FILL_ROW_ON_PHONE = "max-md:flex-auto";

/** Lets a child render its status through the actions' single live region. */
export const XFormActionsLiveContext = createContext<{
  announce: (text: string) => void;
} | null>(null);

/**
 * The Submit/Reset pair shared by `XForm` and `XFormSheet`. Reflects the live
 * form state: disabled while submitting, Reset only enabled once the form is
 * dirty, plus in-flight validation and recent-success indicators.
 */
export function XFormActions({
  labels,
  submitLabel,
  formId,
  showReset = true,
  children,
  className,
}: XFormActionsProps) {
  const form = useXForm();
  const idle = !form.processing;
  const [announcement, setAnnouncement] = useState("");

  let status: ReactNode = null;
  if (idle && form.validating) {
    status = (
      <>
        <Spinner className="size-3" />
        {labels.validating}
      </>
    );
  } else if (idle && form.recentlySuccessful) {
    status = (
      <>
        <Check className="size-3" />
        {labels.saved}
      </>
    );
  } else if (idle && form.isDirty) {
    status = (
      <>
        <span aria-hidden className="size-1.5 rounded-full bg-amber-500" />
        {labels.unsavedDot}
      </>
    );
  }

  return (
    <div
      className={cn("flex flex-wrap items-center gap-2", className)}
      data-slot="form-actions"
    >
      {/* The slot is as wide as the longest status and one line tall at all
          times: a status that appears on the mouse-down which blurs a rich-text
          editor must not move the buttons before the mouse-up lands. */}
      <div className="grid max-md:basis-full" data-slot="form-status">
        <span
          aria-live="polite"
          className="text-muted-foreground col-start-1 row-start-1 flex items-center gap-1.5 text-xs"
          role="status"
        >
          {status}
          {announcement ? (
            <span className="sr-only">{announcement}</span>
          ) : null}
        </span>
        <span
          aria-hidden
          className="invisible col-start-1 row-start-1 grid ps-5 text-xs"
        >
          {[labels.validating, labels.saved, labels.unsavedDot].map((text) => (
            <span className="col-start-1 row-start-1" key={text}>
              {text}
            </span>
          ))}
        </span>
      </div>

      <XFormActionsLiveContext.Provider value={{ announce: setAnnouncement }}>
        {children}
      </XFormActionsLiveContext.Provider>

      {showReset && (
        <Button
          className={cn("text-foreground", FILL_ROW_ON_PHONE)}
          disabled={form.processing || !form.isDirty}
          onClick={() => form.resetAndClearErrors()}
          type="button"
          variant="outline"
        >
          {labels.reset}
        </Button>
      )}

      <Button
        className={FILL_ROW_ON_PHONE}
        disabled={form.processing}
        form={formId}
        type="submit"
      >
        {form.processing && <Spinner />}
        {form.processing ? labels.processing : (submitLabel ?? labels.submit)}
      </Button>
    </div>
  );
}
