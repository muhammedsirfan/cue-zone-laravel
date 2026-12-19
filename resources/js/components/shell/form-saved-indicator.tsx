import { AnimatePresence, motion, useReducedMotion } from "motion/react";

type FormSavedIndicatorProps = {
  /** Inertia's `recentlySuccessful` — true for a moment after a successful submit. */
  show: boolean;
  children?: string;
};

/**
 * The transient "Saved" note that sits beside a settings form's submit button.
 * Fades in on success and out again when Inertia clears `recentlySuccessful`,
 * self-disabling under `prefers-reduced-motion`.
 */
export function FormSavedIndicator({
  show,
  children = "Saved",
}: FormSavedIndicatorProps) {
  const prefersReduced = useReducedMotion();

  return (
    <AnimatePresence>
      {show && (
        <motion.p
          animate={{ opacity: 1 }}
          className="text-sm text-neutral-600"
          exit={prefersReduced ? undefined : { opacity: 0 }}
          initial={prefersReduced ? false : { opacity: 0 }}
          transition={{ duration: 0.2, ease: "easeOut" }}
        >
          {children}
        </motion.p>
      )}
    </AnimatePresence>
  );
}
