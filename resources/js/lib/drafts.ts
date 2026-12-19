import {
  destroy as draftsDestroy,
  store as draftsStore,
} from "@/generated/routes/drafts";

const XSRF_COOKIE_REGEX = /(?:^|;\s*)XSRF-TOKEN=([^;]+)/u;

function readXsrfToken(): string {
  const match = document.cookie.match(XSRF_COOKIE_REGEX);
  return match ? decodeURIComponent(match[1]) : "";
}

function request(
  url: string,
  method: "POST" | "DELETE",
  body?: unknown,
  signal?: AbortSignal
): Promise<Response> {
  return fetch(url, {
    body: body === undefined ? undefined : JSON.stringify(body),
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      ...(body === undefined ? {} : { "Content-Type": "application/json" }),
      "X-XSRF-TOKEN": readXsrfToken(),
    },
    method,
    signal,
  });
}

/**
 * Upserts the caller's draft for one form. `fetch` rather than Inertia's HTTP
 * client so a newer save can abort the one still in flight. Resolves with the
 * server's save time, or `null` on any failure: autosave is best effort and the
 * next change retries.
 */
export async function saveDraft(
  formKey: string,
  payload: Record<string, unknown>,
  signal?: AbortSignal
): Promise<string | null> {
  try {
    const response = await request(
      draftsStore.url(),
      "POST",
      { form_key: formKey, payload },
      signal
    );

    if (!response.ok) {
      return null;
    }

    const body = (await response.json()) as { saved_at?: string };
    return body.saved_at ?? null;
  } catch {
    return null;
  }
}

/** Deletes the caller's draft for one form; resolves whether it succeeded. */
export async function discardDraft(formKey: string): Promise<boolean> {
  try {
    const response = await request(draftsDestroy.url({ formKey }), "DELETE");
    return response.ok;
  } catch {
    return false;
  }
}
