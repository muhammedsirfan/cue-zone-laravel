import { cn } from "cn";
import { Check } from "lucide-react";
import { type ReactNode, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Separator } from "@/components/shadcn/ui/separator";
import { useXForm } from "../use-x-form";
import { useXFormLabels, type XFormLabels } from "../use-x-form-labels";

export type XFormStep = {
  title: string;
  description?: string;
  /**
   * Fields belonging to this step. Advancing validates exactly these against
   * the server via Precognition, so a mistake is caught on the step that owns
   * it rather than at the end.
   */
  names: string[];
  children: ReactNode;
};

type XFormStepperProps = {
  steps: XFormStep[];
  labels?: Partial<XFormLabels>;
  nextLabel?: string;
  backLabel?: string;
  className?: string;
};

/**
 * Splits a long form into steps, validating each before letting the user move
 * on. Only the last step shows the form's submit action, so `XForm`'s own
 * footer should be replaced (pass `footer={null}`) when using this.
 *
 * Steps are kept mounted and hidden rather than unmounted, so a field's value
 * and any uncommitted control state survive stepping back and forth. Everything
 * is in the payload the whole time — this is presentation, not partial submit.
 */
export function XFormStepper({
  steps,
  labels: labelOverrides,
  nextLabel = "Next",
  backLabel = "Back",
  className,
}: XFormStepperProps) {
  const form = useXForm();
  const labels = useXFormLabels(labelOverrides);
  const [index, setIndex] = useState(0);
  const [checking, setChecking] = useState(false);

  const current = steps[index];
  const isLast = index === steps.length - 1;

  const goNext = () => {
    setChecking(true);

    // Marking this step's fields touched scopes the request to them, then
    // Precognition validates against the real server rules — the same ones the
    // final submit applies, so there is no duplicated client schema.
    form.touch(current.names);
    form.validate({
      onPrecognitionSuccess: () => {
        setChecking(false);
        setIndex((position) => Math.min(position + 1, steps.length - 1));
      },
      // Stay put: the offending fields now carry their messages.
      onValidationError: () => setChecking(false),
    });
  };

  return (
    <div className={cn("col-span-full space-y-6", className)}>
      <ol className="flex flex-wrap items-center gap-2">
        {steps.map((step, position) => {
          const done = position < index;
          const active = position === index;

          return (
            <li className="flex items-center gap-2" key={step.title}>
              <span
                aria-current={active ? "step" : undefined}
                className={cn(
                  "flex size-6 shrink-0 items-center justify-center rounded-full border text-xs",
                  done && "border-primary bg-primary text-primary-foreground",
                  active && "border-primary text-primary",
                  !(done || active) && "border-input text-muted-foreground"
                )}
              >
                {done ? <Check className="size-3" /> : position + 1}
              </span>
              <span
                className={cn(
                  "text-sm",
                  active ? "font-medium" : "text-muted-foreground"
                )}
              >
                {step.title}
              </span>
              {position < steps.length - 1 && (
                <Separator className="w-6" orientation="horizontal" />
              )}
            </li>
          );
        })}
      </ol>

      {current.description && (
        <p className="text-muted-foreground text-sm">{current.description}</p>
      )}

      {/* Hidden, not unmounted: stepping back must not discard what a control
          is holding but has not yet committed to the form. */}
      {steps.map((step, position) => (
        <div
          className="grid grid-cols-1 gap-6 md:grid-cols-2"
          hidden={position !== index}
          key={step.title}
        >
          {step.children}
        </div>
      ))}

      <div className="flex items-center gap-2">
        <Button
          disabled={index === 0 || form.processing}
          onClick={() => setIndex((position) => Math.max(position - 1, 0))}
          type="button"
          variant="outline"
        >
          {backLabel}
        </Button>

        {isLast ? (
          <Button disabled={form.processing} type="submit">
            {form.processing ? labels.processing : labels.submit}
          </Button>
        ) : (
          <Button
            disabled={checking || form.processing}
            onClick={goNext}
            type="button"
          >
            {checking ? labels.validating : nextLabel}
          </Button>
        )}
      </div>
    </div>
  );
}
