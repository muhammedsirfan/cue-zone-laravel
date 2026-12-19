import type { ReactNode } from "react";
import {
  Field,
  FieldDescription,
  FieldError,
  FieldLabel,
} from "@/components/shadcn/ui/field";

export type XFieldProps = {
  label?: string;
  htmlFor?: string;
  required?: boolean;
  optional?: boolean;
  /**
   * Text for the `optional` marker. A prop rather than a read of the form's
   * label context, so standalone controls stay independent of `x/form`; a form
   * that translates its chrome passes `labels.optional` through.
   */
  optionalLabel?: string;
  /**
   * Screen-reader text appended to the label of a required field. For controls
   * whose role cannot carry `aria-required` (a popover trigger is a button),
   * which would otherwise announce the visual `*` as nothing.
   */
  requiredHint?: string;
  error?: string;
  description?: string;
  className?: string;
  orientation?: "vertical" | "horizontal" | "responsive";
  children: ReactNode;
};

/**
 * The canonical field surface, currently matching shadcn's `Input` and
 * `InputGroup` as shipped: `rounded-lg`, `border-input`,
 * `bg-transparent` in light mode, `bg-input/30` in dark.
 *
 * This is a project contract, not an inherited default — every control listed
 * below applies it explicitly, including the ones built on `InputGroup`, and
 * none of them may rely on a registry file happening to contain the right
 * classes. `components/shadcn/ui/**` is regenerated wholesale by
 * `pnpm dlx shadcn add --overwrite` (see `.ai/rules/shadcn.md`); a resync is
 * free to change `Input`'s radius, border or background at any time, and the
 * project must decide independently whether to follow. Applying `fieldSurface`
 * explicitly is what lets it decide: `cn` (clsx + tailwind-merge) only
 * resolves a class conflict when both sides declare a class in the *same*
 * conflict group, so every token is spelled out here even where it currently
 * matches the registry value — an omitted value can't out-merge a future
 * registry class in the same group, a present one always does, because it is
 * applied after the registry's own classes in every control's `cn(...)` call.
 *
 * Controls that are not built on `InputGroup` (the `Button`-based popover
 * triggers, the tag container) must apply this, otherwise they render with
 * `border-border` and no light-mode background and read as a different control
 * sitting next to a text input.
 *
 * Focus and invalid rings are NOT included: `Button` and `Input` already ship
 * identical `focus-visible:` / `aria-invalid:` rings. Anything that is neither
 * (a plain container) should add `fieldSurfaceRings` too.
 */
export const fieldSurface =
  "x-field-surface rounded-lg border-input bg-transparent dark:bg-input/30";

/**
 * Focus and invalid rings for a container that is neither a `Button` nor an
 * `Input` — matched to the values those two use so every field agrees.
 */
export const fieldSurfaceRings =
  "focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50";

/** Invalid ring, matched to `Input`'s `aria-invalid:` treatment. */
export const fieldSurfaceInvalid =
  "border-destructive ring-3 ring-destructive/20 dark:border-destructive/50 dark:ring-destructive/40";

/** Id of the label `XField` renders for the control `id`. */
export function fieldLabelId(id?: string): string | undefined {
  return id ? `${id}-label` : undefined;
}

/** Id of the error node `XField` renders for the control `id`. */
export function fieldErrorId(id?: string): string | undefined {
  return id ? `${id}-error` : undefined;
}

/** Id of the description node `XField` renders for the control `id`. */
export function fieldDescriptionId(id?: string): string | undefined {
  return id ? `${id}-description` : undefined;
}

/**
 * The `aria-describedby` a control should carry so screen readers announce its
 * error and description. `XField` renders those nodes with matching ids.
 */
export function fieldDescribedBy({
  id,
  error,
  description,
}: {
  id?: string;
  error?: string;
  description?: string;
}): string | undefined {
  if (!id) {
    return;
  }

  const ids = [
    error ? fieldErrorId(id) : undefined,
    description && !error ? fieldDescriptionId(id) : undefined,
  ].filter(Boolean);

  return ids.length > 0 ? ids.join(" ") : undefined;
}

/**
 * Shared field layout built on shadcn's `Field` primitives so error styling and
 * spacing match the design system. Used by every standalone `x/components`
 * control, so standalone and form usages look identical.
 */
export function XField({
  label,
  htmlFor,
  required,
  optional,
  optionalLabel = "(optional)",
  requiredHint,
  error,
  description,
  className,
  orientation = "vertical",
  children,
}: XFieldProps) {
  return (
    <Field
      className={className}
      data-invalid={error ? true : undefined}
      orientation={orientation}
    >
      {label && (
        <FieldLabel htmlFor={htmlFor} id={fieldLabelId(htmlFor)}>
          {label}
          {required && (
            <span aria-hidden="true" className="text-destructive">
              *
            </span>
          )}
          {required && Boolean(requiredHint) && (
            <span className="sr-only">{requiredHint}</span>
          )}
          {optional && (
            <span className="text-muted-foreground text-xs font-normal">
              {optionalLabel}
            </span>
          )}
        </FieldLabel>
      )}
      {children}
      {description && !error && (
        <FieldDescription id={fieldDescriptionId(htmlFor)}>
          {description}
        </FieldDescription>
      )}
      <FieldError id={fieldErrorId(htmlFor)}>{error}</FieldError>
    </Field>
  );
}
