import { useEffect, useState } from "react";

/** `Date.now()` that re-renders the caller every `intervalMs`, so relative times do not freeze at first render. */
export function useNow(intervalMs: number): number {
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), intervalMs);

    return () => clearInterval(timer);
  }, [intervalMs]);

  return now;
}
