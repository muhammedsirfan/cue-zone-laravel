import { type ReactNode, useState } from "react";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
} from "@/components/shadcn/ui/input-group";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

export type XMoneyProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  /** The amount as a number, or null when empty. */
  value: number | null;
  onChange: (value: number | null) => void;
  onBlur?: () => void;
  /** Leading symbol. Pass a node for an icon. */
  currency?: ReactNode;
  /** Trailing text, e.g. a currency code. */
  suffix?: ReactNode;
  /** Decimal places shown when the field is not focused. */
  precision?: number;
  /** BCP 47 locale for the grouped display. Defaults to the viewer's. */
  locale?: string;
  placeholder?: string;
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

const NON_NUMERIC = /[^0-9.,-]/gu;

/**
 * The separators this locale types with. Guessing from the string alone gets
 * European input wrong as often as it gets it right, so they come from the same
 * `Intl.NumberFormat` that renders the display.
 */
function localeSeparators(locale?: string): { decimal: string; group: string } {
  const parts = new Intl.NumberFormat(locale).formatToParts(12_345.6);
  const decimal = parts.find((part) => part.type === "decimal")?.value ?? ".";
  const group = parts.find((part) => part.type === "group")?.value ?? ",";

  return { decimal, group };
}

/**
 * Parses what the user typed against the display locale: grouping separators are
 * dropped and the locale's decimal separator becomes a `.`, so "19,99" in de-DE
 * and "1,234.5" in en-US both mean what they look like.
 */
function parseAmount(
  raw: string,
  precision: number,
  locale?: string
): number | null {
  const { decimal, group } = localeSeparators(locale);
  const cleaned = raw
    .split(group)
    .join("")
    .split(decimal)
    .join(".")
    .replace(NON_NUMERIC, "");

  if (cleaned === "" || cleaned === "-" || cleaned === ".") {
    return null;
  }

  const parsed = Number(cleaned);

  return Number.isFinite(parsed) ? Number(parsed.toFixed(precision)) : null;
}

function formatAmount(
  value: number,
  precision: number,
  locale?: string
): string {
  return new Intl.NumberFormat(locale, {
    maximumFractionDigits: precision,
    minimumFractionDigits: precision,
  }).format(value);
}

/**
 * Standalone controlled money input: a currency addon, grouped thousands, and
 * a fixed number of decimals.
 *
 * Grouping is applied only while the field is unfocused. Formatting as the user
 * types moves the caret every time a separator is inserted, so the raw
 * keystrokes are kept in a local draft while editing — the same
 * committed-value/draft split `XInputBox` uses for its numeric mode, and for
 * the same reason.
 */
export function XMoney({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  onBlur,
  currency = "$",
  suffix,
  precision = 2,
  locale,
  placeholder,
  id,
  className,
  wrapperClassName,
}: XMoneyProps) {
  const [draft, setDraft] = useState<string | null>(null);

  const display =
    draft ??
    (value === null || value === undefined
      ? ""
      : formatAmount(value, precision, locale));

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={id}
      label={label}
      required={required}
    >
      {/* `fieldSurface` is applied explicitly rather than inherited from the
          registry — see the comment on it in x-field.tsx. */}
      <InputGroup className={fieldSurface}>
        {currency ? (
          <InputGroupAddon align="inline-start">{currency}</InputGroupAddon>
        ) : null}
        <InputGroupInput
          aria-describedby={fieldDescribedBy({ description, error, id })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          className={className}
          disabled={disabled}
          id={id}
          // `decimal`, not `numeric`: the latter offers no decimal point on
          // iOS, which makes cents untypeable.
          inputMode="decimal"
          onBlur={() => {
            setDraft(null);
            onBlur?.();
          }}
          onChange={(event) => {
            setDraft(event.target.value);
            onChange(parseAmount(event.target.value, precision, locale));
          }}
          onFocus={() =>
            // Drop the grouping while editing so the caret stays put.
            setDraft(
              value === null || value === undefined
                ? ""
                : String(value).replace(".", localeSeparators(locale).decimal)
            )
          }
          placeholder={placeholder}
          type="text"
          value={display}
        />
        {suffix ? (
          <InputGroupAddon align="inline-end">{suffix}</InputGroupAddon>
        ) : null}
      </InputGroup>
    </XField>
  );
}
