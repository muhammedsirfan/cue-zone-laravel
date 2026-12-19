import { cn } from "cn";
import {
  type ReactNode,
  useCallback,
  useEffect,
  useRef,
  useState,
} from "react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/shadcn/ui/alert-dialog";
import {
  Sheet,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/shadcn/ui/sheet";
import {
  XSheetContent,
  type XSheetSize,
} from "@/components/x/components/x-sheet";
import { useHistoryBlocker } from "./use-history-blocker";
import { XFormContext, XFormSubmitContext } from "./use-x-form";
import {
  useXFormCore,
  type XFormCoreOptions,
  type XFormMethod,
  type XFormValues,
} from "./use-x-form-core";
import { XFormFlushContext } from "./use-x-form-flush";
import { useXFormLabels, type XFormLabels } from "./use-x-form-labels";
import { XFormActions } from "./x-form-actions";

export type XFormSheetState<T> = {
  isOpen: boolean;
  values: T | undefined;
  closeSheet: () => void;
};

type XFormSheetProps<T extends XFormValues> = Omit<
  XFormCoreOptions<T>,
  "method" | "defaultValues" | "onSuccess" | "submitShortcut"
> & {
  method?: XFormMethod;
  title?: string;
  description?: string;
  submitLabel?: string;
  showReset?: boolean;
  /** Extra buttons before Reset and Submit. */
  actions?: ReactNode;
  /** Override the form chrome's strings (translations). */
  labels?: Partial<XFormLabels>;
  /** Runs after a successful submit, before the sheet closes. */
  onSuccess?: () => void;
  className?: string;
  contentClassName?: string;
  /** How wide the panel opens on a desktop; a phone gets the full width. */
  size?: XSheetSize;
  children: ReactNode;
  sheet: XFormSheetState<T>;
};

/**
 * Inertia-native form in a sheet: from the right on a desktop, from the
 * bottom on a phone. Shares `XFormContext` with `XForm`, so all `XForm*`
 * fields work inside it.
 *
 * The sheet's values become the form's defaults on every open, so Reset
 * returns to the opened row and `isDirty` is measured against it. `action` and
 * `method` stay reactive, so one mounted sheet serves create and edit.
 *
 * Esc, outside click, the X and browser Back ask before discarding a dirty
 * form; Back closes a pristine one.
 */
export function XFormSheet<T extends XFormValues>({
  action,
  method = "post",
  transform,
  onSuccess,
  onError,
  onFinish,
  validationTimeout,
  scrollToFirstError,
  preserveScroll,
  title,
  description,
  submitLabel,
  showReset = true,
  actions,
  labels: labelOverrides,
  className,
  contentClassName,
  size = "md",
  children,
  sheet: { closeSheet, isOpen, values },
}: XFormSheetProps<T>) {
  const labels = useXFormLabels(labelOverrides);
  const [confirmDiscard, setConfirmDiscard] = useState(false);
  const { form, flushRegistry, submit, submitForm, formRef } = useXFormCore<T>({
    action,
    defaultValues: (values ?? {}) as T,
    method,
    onError,
    onFinish,
    onSuccess: () => {
      onSuccess?.();
      closeSheet();
    },
    preserveScroll,
    scrollToFirstError,
    submitShortcut: isOpen,
    transform,
    validationTimeout,
  });

  const confirmFromBack = useRef(false);

  const requestClose = () => {
    if (form.isDirty) {
      setConfirmDiscard(true);
      return;
    }
    closeSheet();
  };

  const blocker = useHistoryBlocker(isOpen, () => {
    confirmFromBack.current = true;
    requestClose();
  });

  const keepEditing = () => {
    if (confirmFromBack.current) {
      blocker.stay();
    }
    confirmFromBack.current = false;
    setConfirmDiscard(false);
  };

  const discard = () => {
    confirmFromBack.current = false;
    setConfirmDiscard(false);
    closeSheet();
  };

  // biome-ignore lint/correctness/useExhaustiveDependencies: `form` is recreated every render
  useEffect(() => {
    if (!isOpen) {
      return;
    }

    if (!values) {
      form.reset();
      form.clearErrors();

      return;
    }

    form.setDefaults(values);
    form.setData(values);
    form.clearErrors();
  }, [isOpen, values]);

  return (
    <XFormContext.Provider value={form}>
      <XFormSubmitContext.Provider value={submitForm}>
        <XFormFlushContext.Provider value={flushRegistry}>
          <Sheet
            onOpenChange={(open) => {
              if (!(open || confirmDiscard)) {
                requestClose();
              }
            }}
            open={isOpen}
          >
            <XSheetContent className={contentClassName} size={size}>
              <form
                className="flex min-h-0 flex-1 flex-col"
                data-slot="x-form"
                noValidate
                onSubmit={submit}
                ref={formRef}
              >
                {(title || description) && (
                  <SheetHeader className="border-b px-5 py-4 pe-12 max-md:pe-16">
                    {title && <SheetTitle>{title}</SheetTitle>}
                    {description && (
                      <SheetDescription>{description}</SheetDescription>
                    )}
                  </SheetHeader>
                )}

                <div
                  className={cn(
                    "grid min-h-0 flex-1 scroll-pb-24 grid-cols-1 content-start gap-6 overflow-y-auto overscroll-contain px-5 py-5",
                    size !== "sm" && size !== "md" && "md:grid-cols-2",
                    className
                  )}
                >
                  {children}
                </div>

                <SheetFooter className="mt-0 border-t px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                  <XFormActions
                    className="justify-end"
                    labels={labels}
                    showReset={showReset}
                    submitLabel={submitLabel}
                  >
                    {actions}
                  </XFormActions>
                </SheetFooter>
              </form>
            </XSheetContent>
          </Sheet>
          <AlertDialog
            onOpenChange={(open) => !open && keepEditing()}
            open={confirmDiscard}
          >
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>{labels.discardTitle}</AlertDialogTitle>
                <AlertDialogDescription>
                  {labels.discardDescription}
                </AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel onClick={keepEditing}>
                  {labels.keepEditing}
                </AlertDialogCancel>
                <AlertDialogAction onClick={discard} variant="destructive">
                  {labels.discard}
                </AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
        </XFormFlushContext.Provider>
      </XFormSubmitContext.Provider>
    </XFormContext.Provider>
  );
}

/**
 * Owns a sheet form's open state. `isOpen` is tracked separately from the
 * values, so `openSheet()` with no arguments opens an empty create form.
 */
export function useXFormSheet<T>(initialValues?: T) {
  const [isOpen, setIsOpen] = useState(false);
  const [values, setValues] = useState<T | undefined>(initialValues);

  const openSheet = useCallback(
    (next?: T) => {
      setValues(next ?? initialValues);
      setIsOpen(true);
    },
    [initialValues]
  );

  const closeSheet = useCallback(() => setIsOpen(false), []);

  return {
    closeSheet,
    openSheet,
    sheet: { closeSheet, isOpen, values },
    values,
  };
}
