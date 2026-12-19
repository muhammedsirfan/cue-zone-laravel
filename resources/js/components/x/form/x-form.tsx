import { cn } from "cn";
import { type ReactNode, useEffect, useId, useState } from "react";
import { createPortal } from "react-dom";
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { useXPageHeading, useXPageSlots } from "../page/x-page-context";
import { XFormErrorSummary } from "./components/x-form-error-summary";
import { useNavigationGuard } from "./use-navigation-guard";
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
import { XFormSectionCardsContext } from "./x-form-section";

export type { XFormMethod, XFormValues } from "./use-x-form-core";

type XFormProps<T extends XFormValues> = Omit<XFormCoreOptions<T>, "method"> & {
  method?: XFormMethod;
  title?: string;
  description?: string;
  submitLabel?: string;
  showReset?: boolean;
  /**
   * `true` wraps the form in one `Card`; `false` renders it bare (inline /
   * nested / auth forms); `"sections"` drops the outer card and draws each
   * `XFormSection` as a card of its own.
   */
  card?: boolean | "sections";
  /** Put Submit and Reset in the surrounding `XPage` header when there is one. */
  inPageHeader?: boolean;
  /** Extra buttons in the footer, before Reset and Submit. */
  actions?: ReactNode;
  /** Replaces the whole footer, including Submit and Reset. */
  footer?: ReactNode;
  /** Bind ⌘/Ctrl+S to the form. Defaults to on unless `footer` replaces Submit. */
  submitShortcut?: boolean;
  /** Warn before navigating away while the form is dirty. */
  guardUnsavedChanges?: boolean;
  /**
   * Re-seed the form when `defaultValues` changes.
   *
   * Inertia's `useForm` captures its initial values on mount, so after a
   * `router.reload()` (or any prop refresh) a page-level form otherwise keeps
   * editing — and resets to — the values it first saw. Opt in for forms whose
   * props can change under them. `XFormSheet` does this unconditionally on
   * open, which is why it needs no flag.
   */
  syncDefaults?: boolean;
  /** Override the form chrome's strings (translations). */
  labels?: Partial<XFormLabels>;
  /** Class on the field grid. */
  className?: string;
  cardClassName?: string;
  children: ReactNode;
};

/**
 * Inertia-native form built on `useForm` with Precognition. Provides the form
 * to field components via `XFormContext`; fields bind by `name` and validate in
 * real time against the server's validation rules (no client schema needed).
 */
export function XForm<T extends XFormValues>({
  action,
  method = "post",
  defaultValues,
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
  card = true,
  inPageHeader = true,
  actions,
  footer,
  submitShortcut = footer === undefined,
  guardUnsavedChanges = true,
  syncDefaults = false,
  labels: labelOverrides,
  className,
  cardClassName,
  children,
}: XFormProps<T>) {
  const labels = useXFormLabels(labelOverrides);
  const formId = useId();
  const slots = useXPageSlots();
  const headerSlot =
    card !== false && inPageHeader ? (slots?.actions ?? null) : null;
  const lendsHeading = Boolean(headerSlot && slots?.takesHeading);
  useXPageHeading({ description, title }, lendsHeading);
  const lentTitle = Boolean(lendsHeading && title);
  const [submitFailed, setSubmitFailed] = useState(false);
  const { form, flushRegistry, submit, submitForm, formRef } = useXFormCore<T>({
    action,
    defaultValues,
    method,
    onError: (errors) => {
      setSubmitFailed(true);
      onError?.(errors);
    },
    onFinish,
    onSuccess: () => {
      setSubmitFailed(false);
      onSuccess?.();
    },
    preserveScroll,
    scrollToFirstError,
    submitShortcut,
    transform,
    validationTimeout,
  });

  const errorCount = Object.values(form.errors).filter(Boolean).length;
  useEffect(() => {
    if (errorCount === 0) {
      setSubmitFailed(false);
    }
  }, [errorCount]);

  // Compared by serialised value: `defaultValues` is almost always an object
  // literal built during render, so an identity check would re-seed (and wipe
  // the user's edits) on every render.
  const serialisedDefaults = JSON.stringify(defaultValues);
  // biome-ignore lint/correctness/useExhaustiveDependencies: keyed by serialised value, and `form` is recreated every render
  useEffect(() => {
    if (!syncDefaults) {
      return;
    }
    form.setDefaults(defaultValues);
    form.setData(defaultValues);
    form.clearErrors();
  }, [syncDefaults, serialisedDefaults]);

  const guardDialog = useNavigationGuard(form.isDirty, {
    enabled: guardUnsavedChanges,
    labels,
  });

  const fields = (
    <div className={cn("grid grid-cols-1 gap-6 md:grid-cols-2", className)}>
      {submitFailed && errorCount >= 2 && (
        <XFormErrorSummary className="col-span-full" />
      )}
      {children}
    </div>
  );

  let buttons: ReactNode = footer;
  if (footer === undefined) {
    buttons = (
      <XFormActions
        formId={formId}
        labels={labels}
        showReset={showReset}
        submitLabel={submitLabel}
      >
        {actions}
      </XFormActions>
    );
  } else if (footer !== null) {
    buttons = (
      <div className="contents" data-slot="form-actions">
        {footer}
      </div>
    );
  }

  return (
    <XFormContext.Provider value={form}>
      <XFormSubmitContext.Provider value={submitForm}>
        <XFormFlushContext.Provider value={flushRegistry}>
          <form
            data-slot="x-form"
            id={formId}
            noValidate
            onSubmit={submit}
            ref={formRef}
          >
            <XFormBody
              buttons={buttons}
              card={card}
              cardClassName={cardClassName}
              description={description}
              fields={fields}
              showFooter={!headerSlot && buttons !== null}
              title={lentTitle ? undefined : title}
            />
          </form>
          {guardDialog}
          {headerSlot && createPortal(buttons, headerSlot)}
        </XFormFlushContext.Provider>
      </XFormSubmitContext.Provider>
    </XFormContext.Provider>
  );
}

type XFormBodyProps = {
  card: boolean | "sections";
  title?: string;
  description?: string;
  fields: ReactNode;
  buttons: ReactNode;
  /** False when the buttons sit in the page header instead. */
  showFooter: boolean;
  cardClassName?: string;
};

/** The chrome around the fields: one card, a card per section, or none. */
function XFormBody({
  card,
  title,
  description,
  fields,
  buttons,
  showFooter,
  cardClassName,
}: XFormBodyProps) {
  if (card === "sections") {
    return (
      <XFormSectionCardsContext.Provider value>
        <div className={cn("space-y-5", cardClassName)}>
          {title ? <h2 className="text-lg font-semibold">{title}</h2> : null}
          {fields}
          {showFooter ? (
            <div className="flex justify-end">{buttons}</div>
          ) : null}
        </div>
      </XFormSectionCardsContext.Provider>
    );
  }

  if (card) {
    return (
      <Card className={cn("shadow-none", cardClassName)}>
        {title ? (
          <CardHeader className={cn("border-b", { "gap-0": !description })}>
            <CardTitle>{title}</CardTitle>
            {description ? (
              <CardDescription>{description}</CardDescription>
            ) : null}
          </CardHeader>
        ) : null}
        <CardContent>{fields}</CardContent>
        {showFooter ? (
          <CardFooter className="bg-card/95 sticky bottom-0 z-20 border-t pb-[max(var(--card-spacing),env(safe-area-inset-bottom))] backdrop-blur">
            {buttons}
          </CardFooter>
        ) : null}
      </Card>
    );
  }

  return (
    <div className={cn("space-y-6", cardClassName)}>
      {title || description ? (
        <div className="space-y-1">
          {title ? <h2 className="text-lg font-semibold">{title}</h2> : null}
          {description ? (
            <p className="text-muted-foreground text-sm">{description}</p>
          ) : null}
        </div>
      ) : null}
      {fields}
      {buttons}
    </div>
  );
}
