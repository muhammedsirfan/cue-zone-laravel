import { useEffect, useState } from "react";
import { records } from "@/generated/routes/search";

export type RecordSearchGroup = {
  label: string;
  items: { label: string; description: string | null; url: string }[];
};

export const MIN_RECORD_SEARCH_LENGTH = 2;
const XSRF = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/u;
const DEBOUNCE_MS = 200;

export function useRecordSearch(query: string): {
  groups: RecordSearchGroup[];
  loading: boolean;
  settledTerm: string;
} {
  const term = query.trim();
  const enabled = term.length >= MIN_RECORD_SEARCH_LENGTH;
  const [result, setResult] = useState<{
    term: string;
    groups: RecordSearchGroup[];
  }>({ groups: [], term: "" });

  useEffect(() => {
    if (!enabled) {
      return;
    }

    const controller = new AbortController();
    const timer = setTimeout(async () => {
      let groups: RecordSearchGroup[] = [];
      try {
        const token = document.cookie.match(XSRF)?.[1];
        const response = await fetch(records.url(), {
          method: "POST",
          body: JSON.stringify({ q: term }),
          credentials: "same-origin",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-XSRF-TOKEN": token ? decodeURIComponent(token) : "",
            "X-Requested-With": "XMLHttpRequest",
          },
          signal: controller.signal,
        });
        if (response.ok) {
          const body = (await response.json()) as {
            groups?: RecordSearchGroup[];
          };
          groups = body.groups ?? [];
        }
      } catch (error) {
        if (error instanceof DOMException && error.name === "AbortError") {
          return;
        }
      }
      if (!controller.signal.aborted) {
        setResult({ groups, term });
      }
    }, DEBOUNCE_MS);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [enabled, term]);

  if (!enabled) {
    return { groups: [], loading: false, settledTerm: "" };
  }

  const settled = result.term === term;

  return {
    groups: settled ? result.groups : [],
    loading: !settled,
    settledTerm: result.term,
  };
}
