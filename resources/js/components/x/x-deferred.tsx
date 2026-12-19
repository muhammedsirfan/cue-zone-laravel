import { usePage } from "@inertiajs/react";
import { AnimatePresence, motion, useReducedMotion } from "motion/react";
import type { ReactNode } from "react";

type XDeferredProps = {
  /**
   * The deferred prop key(s) to wait for. Matches the `Inertia::defer(...)` key
   * on the controller. Top-level keys only (the convention in this app).
   */
  data: string | string[];
  /** Placeholder shown while the prop(s) load (usually a skeleton). */
  fallback: ReactNode;
  /** Rendered once every `data` key is resolved. */
  children: ReactNode;
  className?: string;
};

/**
 * A smooth replacement for Inertia's `<Deferred>`. Inertia auto-loads deferred
 * props via the router, so this only owns *presentation*: it reads the prop
 * directly and crossfades `fallback → children` with `AnimatePresence` (the
 * skeleton fades out, then the content fades in) instead of the hard cut/pop of
 * the built-in component. Self-disables under `prefers-reduced-motion`.
 *
 * The swap plays once; later partial reloads keep the prop defined (Inertia
 * never unsets it mid-reload), so nothing re-animates.
 */
export function XDeferred({
  data,
  fallback,
  children,
  className,
}: XDeferredProps) {
  const page = usePage();
  const prefersReduced = useReducedMotion();

  const keys = Array.isArray(data) ? data : [data];
  const ready = keys.every((key) => page.props[key] !== undefined);

  return (
    <AnimatePresence initial={false} mode="wait">
      <motion.div
        animate={{ opacity: 1 }}
        className={className}
        exit={prefersReduced ? undefined : { opacity: 0 }}
        initial={ready && !prefersReduced ? { opacity: 0 } : false}
        key={ready ? "content" : "fallback"}
        transition={{ duration: ready ? 0.5 : 0.25, ease: "easeOut" }}
      >
        {ready ? children : fallback}
      </motion.div>
    </AnimatePresence>
  );
}
