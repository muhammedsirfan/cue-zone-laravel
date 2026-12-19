import type { ComponentPropsWithoutRef, MouseEvent } from "react";
import { toast as manager } from "@/components/shadcn/ui/toast";

/** Toast kinds the `ToastIcon` in `ui/toast.tsx` renders an icon for. */
export type ToastType = "success" | "info" | "warning" | "error" | "loading";

/** Actionable toasts stay longer than the provider's 5s default. */
const ACTION_TIMEOUT = 10_000;

/** A single button rendered by `ToastAction` in `ui/toast.tsx`. */
export type ToastActionOptions = {
  /** The button label. */
  label: string;
  onClick: (event: MouseEvent<HTMLButtonElement>) => void;
  /** Leave the toast open after the action runs. Defaults to dismissing it. */
  keepOpen?: boolean;
};

export type ToastOptions = {
  /**
   * Reusing an id updates that toast in place and restarts its dismiss timer,
   * so a burst of identical failures collapses into one.
   */
  id?: string;
  description?: string;
  /** Milliseconds before auto-dismiss. Defaults to 10s with an action, 5s without. */
  timeout?: number;
  /** An action button, e.g. `{ label: "Undo", onClick: restore }`. */
  action?: ToastActionOptions;
};

/**
 * Fields are replaced, not merged: an update without `action` clears an existing one.
 */
export type ToastUpdateOptions = {
  type?: ToastType;
  title?: string;
  description?: string;
  timeout?: number;
  action?: ToastActionOptions;
};

/**
 * Maps `action` onto Base UI's `actionProps`, closing the toast after the click
 * unless the caller opts out.
 */
const toActionProps = (
  action: ToastActionOptions | undefined,
  dismiss: () => void
): ComponentPropsWithoutRef<"button"> | undefined => {
  if (!action) {
    return;
  }

  return {
    children: action.label,
    onClick: (event) => {
      action.onClick(event);

      if (!action.keepOpen) {
        dismiss();
      }
    },
  };
};

const toActionOptions = (
  action: ToastActionOptions | undefined,
  timeout: number | undefined,
  dismiss: () => void
) => ({
  actionProps: toActionProps(action, dismiss),
  timeout: timeout ?? (action ? ACTION_TIMEOUT : undefined),
});

const show = (
  type: ToastType,
  message: string,
  options?: ToastOptions
): string => {
  const { action, timeout, ...rest } = options ?? {};
  // Assigned before any click can fire, so the handler closes over the real id.
  let id = "";

  id = manager.add({
    ...rest,
    ...toActionOptions(action, timeout, () => manager.close(id)),
    title: message,
    type,
  });

  return id;
};

/** Change a live toast. */
const update = (id: string, options: ToastUpdateOptions): void => {
  const { action, timeout, ...rest } = options;

  manager.update(id, {
    ...rest,
    ...toActionOptions(action, timeout, () => manager.close(id)),
  });
};

/** One stage of a promise toast. */
export type ToastStage = {
  title: string;
  description?: string;
  timeout?: number;
  action?: ToastActionOptions;
};

type ToastStageInput<T> =
  | string
  | ToastStage
  | ((value: T) => string | ToastStage);

export type ToastPromiseMessages<T> = {
  loading: string | ToastStage;
  success: ToastStageInput<T>;
  error: ToastStageInput<unknown>;
};

/**
 * Base UI maps a bare string onto `description`; the rest of this app puts the
 * message in `title`, so normalise here to keep promise toasts consistent.
 */
const toStage = (stage: string | ToastStage): ToastStage =>
  typeof stage === "string" ? { title: stage } : stage;

const resolveStage = <T>(stage: ToastStageInput<T>, value: T): ToastStage =>
  toStage(typeof stage === "function" ? stage(value) : stage);

/**
 * Wrapper over the Base UI toast manager from `ui/toast.tsx`, keeping the
 * `toast.error("...")` call shape so that file stays in sync with the registry.
 */
export const toast = {
  /** Dismiss one toast by id, or all of them when called with no argument. */
  dismiss: (id?: string) => manager.close(id),
  error: (message: string, options?: ToastOptions) =>
    show("error", message, options),
  info: (message: string, options?: ToastOptions) =>
    show("info", message, options),
  loading: (message: string, options?: ToastOptions) =>
    show("loading", message, options),
  /**
   * Drive one toast through a promise: `loading` → `success` | `error`. The
   * rejection is re-thrown, so callers can still `catch`.
   *
   * Built on `add` + `update` rather than the manager's own `promise()`, which
   * hides the toast id a stage action needs to dismiss itself.
   */
  promise: async <T>(
    promise: Promise<T>,
    messages: ToastPromiseMessages<T>
  ): Promise<T> => {
    const { title, ...loading } = toStage(messages.loading);
    const id = show("loading", title, loading);

    try {
      const value = await promise;

      update(id, { ...resolveStage(messages.success, value), type: "success" });

      return value;
    } catch (reason) {
      update(id, { ...resolveStage(messages.error, reason), type: "error" });

      throw reason;
    }
  },
  success: (message: string, options?: ToastOptions) =>
    show("success", message, options),
  update,
  warning: (message: string, options?: ToastOptions) =>
    show("warning", message, options),
};
