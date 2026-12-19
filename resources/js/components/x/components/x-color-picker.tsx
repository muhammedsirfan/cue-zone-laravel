import { cn } from "cn";
import Color from "color";
import { useId, useState } from "react";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupInput,
} from "@/components/shadcn/ui/input-group";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import {
  ColorPicker,
  ColorPickerAlpha,
  ColorPickerEyeDropper,
  ColorPickerHue,
  type ColorPickerProps,
  ColorPickerSelection,
} from "@/components/vendor/color-picker";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

/** `#rrggbb`, or `#rrggbbaa` when the field opts into alpha. */
const HEX_REGEX = /^#[0-9a-f]{6}([0-9a-f]{2})?$/iu;

const CHECKERBOARD =
  'url("data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAAAMUlEQVQ4T2NkYGAQYcAP3uCTZhw1gGGYhAGBZIA/nYDCgBDAm9BGDWAAJyRCgLaBCAAgXwixzAS0pgAAAABJRU5ErkJggg==") left center';

/** Alpha 0-1 as the two lowercase hex digits `#rrggbbaa` expects. */
function alphaToHex(alpha: number): string {
  const clamped = Math.min(Math.max(alpha, 0), 1);
  return Math.round(clamped * 255)
    .toString(16)
    .padStart(2, "0");
}

/**
 * The vendor picker emits `[r, g, b, a]`; the field stores a hex string. Alpha
 * is dropped entirely unless the field opted in, so a non-alpha field can never
 * be handed an 8-digit value it did not ask for.
 */
function rgbaToHex(rgba: number[], withAlpha: boolean): string {
  const [red, green, blue, alpha = 1] = rgba;
  const base = Color.rgb(red, green, blue).hex().toLowerCase();

  return withAlpha ? `${base}${alphaToHex(alpha)}` : base;
}

/**
 * Case- and length-normalised, so the equality check that breaks the feedback
 * loop below is not fooled by `#FFF000` vs `#fff000`.
 */
function normalizeHex(value: string | null, withAlpha: boolean): string {
  if (!(value && HEX_REGEX.test(value))) {
    return "";
  }
  const lower = value.toLowerCase();

  if (withAlpha) {
    return lower.length === 7 ? `${lower}ff` : lower;
  }
  return lower.slice(0, 7);
}

export type XColorPickerProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  /** A `#rrggbb` hex string, or `#rrggbbaa` when `alpha` is set. */
  value: string | null;
  onChange: (value: string) => void;
  onBlur?: () => void;
  /**
   * Offer an opacity slider and store it in the value, widening the stored
   * shape from `#rrggbb` to `#rrggbbaa`. Off by default: most colours (brand,
   * theme, category) have no use for transparency, and the narrower value is
   * easier to validate and consume.
   */
  alpha?: boolean;
  /** Quick-pick swatches. */
  presets?: string[];
  id?: string;
  className?: string;
  wrapperClassName?: string;
};

/**
 * Standalone controlled colour picker: an editable hex field whose swatch opens
 * a full picker — saturation/brightness area, hue, optional opacity, and an
 * eyedropper where the browser supports one.
 *
 * The picker itself is the vendored `components/vendor/color-picker`. The
 * adapter lives here rather than there because vendor code is re-pullable from
 * its registry and local edits get overwritten.
 *
 * The hex input stays editable on purpose: the vendor's own format inputs are
 * `readOnly`, so composing them instead would have removed the ability to type
 * or paste a colour.
 */
export function XColorPicker({
  label,
  description,
  required,
  error,
  disabled,
  value,
  onChange,
  onBlur,
  alpha = false,
  presets,
  id,
  className,
  wrapperClassName,
}: XColorPickerProps) {
  const generatedId = useId();
  const controlId = id ?? generatedId;
  const [open, setOpen] = useState(false);

  const current = value ?? "";
  const normalized = normalizeHex(current, alpha);
  // The picker needs a complete colour; a half-typed hex keeps the last valid
  // one on screen rather than snapping the preview to black on every keystroke.
  const pickerValue = normalized || "#000000";

  const handlePickerChange = (rgba: number[]) => {
    const next = rgbaToHex(rgba, alpha);

    // Belt-and-braces, not a fix for a live bug: the vendor root currently
    // blocks re-entry with its own `isControlledUpdate`/`isInitialized` flags,
    // and attempts to provoke a loop through it did not. But it holds state as
    // HSL, re-emits whenever the controlled value is applied, and lists
    // `onChange` in that effect's dependencies while this adapter builds a
    // fresh handler each render — so the loop is one vendor re-pull away.
    // Dropping an emission that would not change the value costs nothing and
    // makes the adapter independent of those internals.
    if (next === normalized) {
      return;
    }

    onChange(next);
  };

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={controlId}
      label={label}
      required={required}
    >
      {/* The swatch rides in the group's leading addon so it shares the field
          border and picks up the same focus/invalid ring as the hex input. */}
      <InputGroup>
        <InputGroupAddon align="inline-start">
          <Popover onOpenChange={setOpen} open={open}>
            <PopoverTrigger
              aria-label={label ? `${label} colour picker` : "Colour picker"}
              className={cn(
                fieldSurface,
                "size-5 shrink-0 cursor-pointer border p-0 disabled:cursor-not-allowed disabled:opacity-50"
              )}
              disabled={disabled}
              style={{ background: CHECKERBOARD }}
            >
              {/* Separate layer so a translucent colour reads against the
                  checkerboard rather than against the page. */}
              <span
                className="block size-full rounded-[3px]"
                style={{ backgroundColor: normalized || "transparent" }}
              />
            </PopoverTrigger>
            <PopoverContent align="start" className="w-64 space-y-3 p-3">
              <ColorPicker
                className="gap-3"
                // The vendor prop type is `HTMLAttributes<HTMLDivElement>`
                // intersected with its own callback, so it demands a function
                // that is simultaneously a DOM ChangeEventHandler. Nothing can
                // satisfy both; at runtime only the callback is ever invoked.
                onChange={
                  handlePickerChange as unknown as ColorPickerProps["onChange"]
                }
                value={pickerValue}
              >
                <ColorPickerSelection className="h-32 w-full" />
                <div className="flex items-center gap-2">
                  {/* Chromium-only API; offering a button that always throws
                      is worse than not offering one. */}
                  {typeof window !== "undefined" && "EyeDropper" in window && (
                    <ColorPickerEyeDropper />
                  )}
                  <div className="flex-1 space-y-2">
                    <ColorPickerHue />
                    {alpha && <ColorPickerAlpha />}
                  </div>
                </div>
              </ColorPicker>
            </PopoverContent>
          </Popover>
        </InputGroupAddon>
        <InputGroupInput
          aria-describedby={fieldDescribedBy({
            description,
            error,
            id: controlId,
          })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          className={cn("font-mono", className)}
          disabled={disabled}
          id={controlId}
          onBlur={onBlur}
          onChange={(event) => onChange(event.target.value)}
          placeholder={alpha ? "#000000ff" : "#000000"}
          spellCheck={false}
          value={current}
        />
      </InputGroup>

      {presets && presets.length > 0 && (
        <div className="flex flex-wrap gap-1.5 pt-1">
          {presets.map((preset) => (
            <button
              aria-label={preset}
              className={cn(
                "border-input size-6 rounded-md border transition-transform hover:scale-110",
                current.toLowerCase() === preset.toLowerCase() &&
                  "ring-ring ring-offset-background ring-2 ring-offset-1"
              )}
              disabled={disabled}
              key={preset}
              onClick={() => onChange(preset)}
              style={{ backgroundColor: preset }}
              type="button"
            />
          ))}
        </div>
      )}
    </XField>
  );
}
