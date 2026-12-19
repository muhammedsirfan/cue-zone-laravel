import { useEffect, useRef, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { formatDateTime } from "@/lib/datetime";
import { discardDraft } from "@/lib/drafts";
import { useXForm } from "../use-x-form";

type XFormDraftNoticeProps = {
  /** The saved draft the page received, or null when there is none. */
  draft: { payload: Record<string, unknown>; saved_at: string } | null;
  formKey: string;
  /** What the form creates, for the sentence: "an unfinished {noun}". */
  noun: string;
  discardLabel?: string;
};

/**
 * Offers to resume or throw away a saved draft. Place it as the first child of
 * the form. Continue merges the draft over the current values and leaves the
 * form dirty, so the unsaved-changes guard and autosave keep working; a Reset
 * after Continue throws the draft away. Typing into the form instead hides the
 * notice: the user chose to start fresh.
 */
export function XFormDraftNotice({
  draft,
  formKey,
  noun,
  discardLabel = "Discard draft",
}: XFormDraftNoticeProps) {
  const form = useXForm();
  const [dismissed, setDismissed] = useState(false);
  const [continued, setContinued] = useState(false);
  const dirtySinceContinue = useRef(false);

  useEffect(() => {
    if (form.isDirty) {
      setDismissed(true);
    }

    if (!continued) {
      return;
    }

    if (form.isDirty) {
      dirtySinceContinue.current = true;
    } else if (dirtySinceContinue.current) {
      dirtySinceContinue.current = false;
      setContinued(false);
      discardDraft(formKey);
    }
  }, [form.isDirty, continued, formKey]);

  if (!draft || dismissed) {
    return null;
  }

  return (
    <div
      className="bg-muted/50 col-span-full flex flex-wrap items-center justify-between gap-2 rounded-md border p-3"
      role="status"
    >
      <p className="text-sm">
        You have an unfinished {noun} from {formatDateTime(draft.saved_at)}.
      </p>
      <div className="flex gap-2">
        <Button
          onClick={() => {
            form.setData({ ...form.data, ...draft.payload });
            setContinued(true);
            setDismissed(true);
          }}
          size="sm"
          type="button"
        >
          Continue
        </Button>
        <Button
          onClick={async () => {
            if (await discardDraft(formKey)) {
              setDismissed(true);
            }
          }}
          size="sm"
          type="button"
          variant="outline"
        >
          {discardLabel}
        </Button>
      </div>
    </div>
  );
}
