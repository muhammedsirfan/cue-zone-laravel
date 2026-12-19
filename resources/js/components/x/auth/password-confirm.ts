import { router } from "@inertiajs/react";

type VisitOptions = NonNullable<Parameters<typeof router.visit>[1]>;

/** Fields of a started visit that describe the request rather than how to run it. */
const INTERNAL_FIELDS = [
  "id",
  "url",
  "completed",
  "cancelled",
  "interrupted",
] as const;

type StartedVisit = { method: string; url: URL } & Record<string, unknown>;

/** A write the server refused until the password is confirmed again. */
export type PendingWrite = {
  url: string;
  options: VisitOptions;
};

/** The slice of `router` the watcher needs; tests pass a fake. */
export type EventSource = {
  on: (name: string, listener: (event: never) => unknown) => () => void;
};

/** How the server wants the confirmation: the password, or an emailed code for a user without one. */
export type ConfirmMode = "password" | "code";

/** True for the 423 `RequirePasswordForInertia` sends to an Inertia write. */
export function isConfirmRequest(response: {
  status: number;
  data: unknown;
}): boolean {
  const { data } = response;

  return (
    response.status === 423 &&
    typeof data === "object" &&
    data !== null &&
    (data as { confirm?: unknown }).confirm === true
  );
}

/** What `router.visit` needs to repeat a visit: its callbacks, method and data, minus the bookkeeping. */
export function replayableVisit(visit: StartedVisit): PendingWrite {
  const options: Record<string, unknown> = { ...visit };

  for (const field of INTERNAL_FIELDS) {
    delete options[field];
  }

  return { options: options as VisitOptions, url: visit.url.href };
}

/**
 * Tracks the writes (POST, PUT, PATCH, DELETE) Inertia has in flight, and
 * hands the refused one to `onConfirmRequired` when the server answers with
 * the password-confirmation 423. The payload lives in browser memory only.
 *
 * The 423 does not say which visit it answers, so a write is replayed only
 * when it is the one in flight; with overlapping writes the dialog confirms
 * the password and replays nothing (`null`), rather than repeat the wrong one.
 *
 * Returns the cleanup that removes the listeners.
 */
export function watchForPasswordConfirmation(
  onConfirmRequired: (write: PendingWrite | null, mode: ConfirmMode) => void,
  source: EventSource = router as unknown as EventSource
): () => void {
  const inFlight = new Map<unknown, PendingWrite>();

  const stopStart = source.on("start", ((event: {
    detail: { visit: StartedVisit };
  }) => {
    const { visit } = event.detail;

    if (visit.method !== "get") {
      inFlight.set(visit.id, replayableVisit(visit));
    }
  }) as (event: never) => unknown);

  const stopFinish = source.on("finish", ((event: {
    detail: { visit: StartedVisit };
  }) => {
    inFlight.delete(event.detail.visit.id);
  }) as (event: never) => unknown);

  const stopException = source.on("httpException", ((event: {
    detail: { response: { status: number; data: unknown } };
    preventDefault: () => void;
  }) => {
    if (inFlight.size === 0 || !isConfirmRequest(event.detail.response)) {
      return;
    }

    event.preventDefault();
    onConfirmRequired(
      inFlight.size === 1 ? [...inFlight.values()][0] : null,
      (event.detail.response.data as { mode?: unknown }).mode === "code"
        ? "code"
        : "password"
    );
  }) as (event: never) => unknown);

  return () => {
    stopStart();
    stopFinish();
    stopException();
  };
}
