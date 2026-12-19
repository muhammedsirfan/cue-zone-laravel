import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
} from "react";

type FlushCallback = () => void;

export type XFormFlushApi = {
  /**
   * Register a callback that pushes a field's deferred (debounced) value into
   * the form. Returns the unregister function.
   */
  register: (flush: FlushCallback) => () => void;
  /** Run every registered flush. Call this immediately before submitting. */
  flushAll: () => void;
};

export const XFormFlushContext = createContext<XFormFlushApi | null>(null);

/**
 * Form-side: owns the set of registered flush callbacks.
 *
 * Some fields (the rich-text editor) debounce their `setData` so a keystroke
 * does not re-render every field. Inertia's `submit` reads the data ref that
 * `setData` writes synchronously, so flushing here — in the same tick, just
 * before `form.submit()` — is enough to guarantee the submitted payload is
 * current.
 */
export function useXFormFlushRegistry(): XFormFlushApi {
  const callbacks = useRef(new Set<FlushCallback>());

  const register = useCallback((flush: FlushCallback) => {
    callbacks.current.add(flush);
    return () => {
      callbacks.current.delete(flush);
    };
  }, []);

  const flushAll = useCallback(() => {
    for (const flush of callbacks.current) {
      flush();
    }
  }, []);

  return useMemo(() => ({ flushAll, register }), [flushAll, register]);
}

/**
 * Field-side: registers `flush` for the lifetime of the component. A no-op
 * outside an `<XForm>` / `<XFormSheet>`, so fields stay usable standalone.
 */
export function useRegisterXFormFlush(flush: FlushCallback): void {
  const context = useContext(XFormFlushContext);
  const flushRef = useRef(flush);
  flushRef.current = flush;

  useEffect(() => {
    if (!context) {
      return;
    }
    return context.register(() => flushRef.current());
  }, [context]);
}
