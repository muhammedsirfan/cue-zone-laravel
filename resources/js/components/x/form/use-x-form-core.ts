import { useForm } from "@inertiajs/react";
import { type FormEvent, type RefObject, useEffect, useRef } from "react";
import { useT } from "@/lib/i18n";
import { toast } from "@/lib/toast";
import { isSentinelCurrent } from "./use-history-blocker";
import { useSubmitShortcut } from "./use-submit-shortcut";
import type { XFormApi } from "./use-x-form";
import { useXFormFlushRegistry, type XFormFlushApi } from "./use-x-form-flush";

/** Every method Inertia can submit a form with. */
export type XFormMethod = "post" | "put" | "patch" | "delete" | "get";

// biome-ignore lint/suspicious/noExplicitAny: form data shape is per-form/dynamic
export type XFormValues = Record<string, any>;

export type XFormErrors = Record<string, string>;

export type XFormCoreOptions<T extends XFormValues> = {
  /** Submit URL (Wayfinder `.url()`). May change between renders. */
  action: string;
  /** Submit method. May change between renders (e.g. create vs. edit). */
  method: XFormMethod;
  defaultValues: T;
  /** Mutate the payload before it is sent (e.g. flatten/rename fields). */
  transform?: (data: T) => object;
  onSuccess?: () => void;
  onError?: (errors: XFormErrors) => void;
  onFinish?: () => void;
  /** Precognition debounce in ms. Inertia's default is 1500. */
  validationTimeout?: number;
  /** Focus + scroll to the first invalid control when a submit fails. */
  scrollToFirstError?: boolean;
  preserveScroll?: boolean;
  /** Bind ⌘/Ctrl+S to this form's submit. */
  submitShortcut?: boolean;
};

export type XFormCore = {
  form: XFormApi;
  flushRegistry: XFormFlushApi;
  submit: (event?: FormEvent) => void;
  /** `submit` with a stable identity, for buttons outside the form's footer. */
  submitForm: () => void;
  formRef: RefObject<HTMLFormElement | null>;
};

/**
 * Returns a callback with a stable identity that always reads the latest
 * `value`. Inertia captures the method/url callbacks once on mount, so passing
 * a fresh inline closure would pin them to the first render's values.
 */
function useStableGetter<V>(value: V): () => V {
  const valueRef = useRef(value);
  valueRef.current = value;

  const getterRef = useRef<() => V>(() => valueRef.current);
  return getterRef.current;
}

/** Inertia's own Precognition debounce, used when a form sets none. */
const DEFAULT_VALIDATION_TIMEOUT = 1500;

const INVALID_CONTROL_SELECTOR =
  '[aria-invalid="true"]:not([aria-hidden="true"])';

/** Scrolls a control to the middle of the viewport and focuses it. */
export function revealControl(control: HTMLElement): void {
  const reduceMotion =
    window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ?? false;

  control.scrollIntoView({
    behavior: reduceMotion ? "auto" : "smooth",
    block: "center",
  });
  control.focus({ preventScroll: true });
}

/**
 * Focus and reveal the first invalid control. Runs on the next frame so the
 * freshly-set errors have been painted before we look for them.
 */
function focusFirstInvalidControl(form: HTMLFormElement | null): void {
  if (!form) {
    return;
  }

  requestAnimationFrame(() => {
    const control = form.querySelector<HTMLElement>(INVALID_CONTROL_SELECTOR);

    if (control) {
      revealControl(control);
    }
  });
}

/**
 * Toasts the first error when no control on screen is marked invalid (a key the
 * form has no field for), which would otherwise fail the submit with nothing
 * visible.
 */
function toastUnshownError(
  form: HTMLFormElement | null,
  errors: XFormErrors,
  t: ReturnType<typeof useT>
): void {
  if (!form) {
    return;
  }

  requestAnimationFrame(() => {
    const message = Object.values(errors).find(Boolean);

    if (message && !form.querySelector(INVALID_CONTROL_SELECTOR)) {
      toast.error(t("ui.forms.not_saved", { message }));
    }
  });
}

/**
 * The engine shared by `XForm` and `XFormSheet`: an Inertia v3 Precognition
 * form whose method/url stay reactive, a registry that flushes debounced fields
 * before the payload is read, a `transform` registered once (so Precognition
 * validates the same shape that is submitted), and submit-failure handling.
 */
export function useXFormCore<T extends XFormValues>({
  action,
  method,
  defaultValues,
  transform,
  onSuccess,
  onError,
  onFinish,
  validationTimeout,
  scrollToFirstError = true,
  preserveScroll = true,
  submitShortcut = true,
}: XFormCoreOptions<T>): XFormCore {
  const getMethod = useStableGetter(method);
  const getAction = useStableGetter(action);

  const t = useT();
  const form = useForm<T>(getMethod, getAction, defaultValues);
  const flushRegistry = useXFormFlushRegistry();
  const formRef = useRef<HTMLFormElement | null>(null);

  const transformRef = useRef(transform);
  transformRef.current = transform;

  // Registered once: Inertia stores the callback on a ref, and registering it
  // form-wide (rather than per submit) means Precognition validates the same
  // payload shape the submit will send.
  // biome-ignore lint/correctness/useExhaustiveDependencies: register on mount only
  useEffect(() => {
    form.transform(
      (data) => (transformRef.current ? transformRef.current(data) : data) as T
    );
  }, []);

  // biome-ignore lint/correctness/useExhaustiveDependencies: `form` is recreated every render
  useEffect(() => {
    if (validationTimeout !== undefined) {
      form.setValidationTimeout(validationTimeout);
    }
  }, [validationTimeout]);

  const submit = (event?: FormEvent) => {
    event?.preventDefault();

    // XFormActions disables the BUTTON while processing, but Enter inside any
    // text input submits the form natively and bypasses it. Inertia cancels the
    // first request client-side, yet the server has already accepted it — so two
    // quick Enter presses on a create form insert two records.
    if (form.processing) {
      return;
    }

    // Fields that debounce their writes (the rich-text editor) commit first, so
    // the payload below can never miss the last keystroke.
    flushRegistry.flushAll();

    // Re-arming drops a pending debounced validate, whose late response would
    // wipe errors only the submit returns (rules enforced in an action).
    form.setValidationTimeout(validationTimeout ?? DEFAULT_VALIDATION_TIMEOUT);

    form.submit({
      onError: (errors) => {
        onError?.(errors as XFormErrors);
        toastUnshownError(formRef.current, errors as XFormErrors, t);

        if (scrollToFirstError) {
          focusFirstInvalidControl(formRef.current);
        }
      },
      onFinish,
      onSuccess,
      preserveScroll,
      replace: isSentinelCurrent(),
    });
  };

  const submitRef = useRef(submit);
  submitRef.current = submit;
  const submitForm = useRef(() => submitRef.current()).current;

  useSubmitShortcut(submitForm, submitShortcut);

  return {
    flushRegistry,
    form: form as unknown as XFormApi,
    formRef,
    submit,
    submitForm,
  };
}
