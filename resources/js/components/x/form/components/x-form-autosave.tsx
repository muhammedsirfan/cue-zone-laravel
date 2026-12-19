import { useContext, useEffect, useRef, useState } from "react";
import { formatTime } from "@/lib/datetime";
import { saveDraft } from "@/lib/drafts";
import { useXForm } from "../use-x-form";
import { XFormActionsLiveContext } from "../x-form-actions";

type XFormAutosaveProps = {
  /** Identifies the form on the server; one live draft per user and key. */
  formKey: string;
  /** Quiet time after the last change before saving, in milliseconds. */
  delay?: number;
  /** Field names never sent to the server, at any depth (uploads, say). */
  exclude?: string[];
};

type Status =
  | { state: "idle" }
  | { state: "saving" }
  | { state: "saved"; at: string }
  | { state: "failed" };

const PASSWORD_KEY = /password/iu;

/**
 * A copy of `data` without the excluded keys and anything that looks like a
 * password, at any depth. Passwords never belong in a draft whatever the form
 * asks for, and the server strips them too.
 */
export function withoutSecrets(
  data: Record<string, unknown>,
  exclude: string[]
): Record<string, unknown> {
  const clean = (value: unknown): unknown => {
    if (Array.isArray(value)) {
      return value.map(clean);
    }

    if (value && Object.getPrototypeOf(value) === Object.prototype) {
      return Object.fromEntries(
        Object.entries(value as Record<string, unknown>)
          .filter(([key]) => !(exclude.includes(key) || PASSWORD_KEY.test(key)))
          .map(([key, nested]) => [key, clean(nested)])
      );
    }

    return value;
  };

  return clean(data) as Record<string, unknown>;
}

/**
 * Saves the form's values as a server-side draft while the user types.
 *
 * Opening a form and leaving saves nothing: it stays quiet until the values
 * differ from the ones at mount, and while a submit is running. A newer save
 * aborts the one in flight, and unmounting cancels whatever is pending so a
 * save cannot land after a successful submit has navigated away. A failure
 * shows as "Draft not saved" without a toast; the next change retries. Render
 * it in the form's `actions`.
 */
export function XFormAutosave({
  formKey,
  delay = 3000,
  exclude = [],
}: XFormAutosaveProps) {
  const form = useXForm();
  const [status, setStatus] = useState<Status>({ state: "idle" });
  const excludeKey = JSON.stringify(exclude);
  const serialised = JSON.stringify(
    withoutSecrets(form.data, JSON.parse(excludeKey) as string[])
  );
  const initial = useRef(serialised);
  const inFlight = useRef<AbortController | null>(null);

  useEffect(() => {
    if (form.processing) {
      inFlight.current?.abort();
      setStatus((current) =>
        current.state === "saving" ? { state: "idle" } : current
      );
      return;
    }

    if (serialised === initial.current) {
      return;
    }

    const timer = setTimeout(async () => {
      inFlight.current?.abort();
      const controller = new AbortController();
      inFlight.current = controller;
      setStatus({ state: "saving" });

      const savedAt = await saveDraft(
        formKey,
        JSON.parse(serialised) as Record<string, unknown>,
        controller.signal
      );

      if (controller.signal.aborted) {
        return;
      }

      setStatus(
        savedAt ? { at: savedAt, state: "saved" } : { state: "failed" }
      );
    }, delay);

    return () => clearTimeout(timer);
  }, [serialised, form.processing, formKey, delay]);

  useEffect(() => () => inFlight.current?.abort(), []);

  let text = "";
  if (status.state === "saving") {
    text = "Saving draft…";
  } else if (status.state === "saved") {
    text = `Draft saved ${formatTime(status.at)}`;
  } else if (status.state === "failed") {
    text = "Draft not saved";
  }

  const live = useContext(XFormActionsLiveContext);
  const announce = live?.announce;

  useEffect(() => {
    announce?.(text);

    return () => announce?.("");
  }, [announce, text]);

  if (live) {
    return (
      <span aria-hidden className="text-muted-foreground text-xs">
        {text}
      </span>
    );
  }

  return (
    <span
      aria-live="polite"
      className="text-muted-foreground text-xs"
      role="status"
    >
      {text}
    </span>
  );
}
