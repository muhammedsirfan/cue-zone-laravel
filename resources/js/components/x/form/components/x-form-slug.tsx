import { Link2, Lock, Unlock } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { InputGroupButton } from "@/components/shadcn/ui/input-group";
import { XInputBox } from "@/components/x/components/x-input-box";
import { slugify } from "@/lib/slug";
import { useXField } from "../use-x-field";

type XFormSlugProps = {
  name: string;
  /** Field to derive the slug from, e.g. "title". */
  from: string;
  label?: string;
  description?: string;
  placeholder?: string;
  wrapperClassName?: string;
  className?: string;
  disabled?: boolean;
  required?: boolean;
};

/**
 * Form-bound slug that tracks another field until the user takes it over.
 *
 * Auto-following stops the moment the slug is edited by hand, and an existing
 * value (an edit form) starts locked — a published URL changing because someone
 * fixed a typo in the title is rarely what anyone wants. The padlock toggles
 * back to following.
 */
export function XFormSlug({
  name,
  from,
  label = "Slug",
  description,
  placeholder,
  wrapperClassName,
  className,
  disabled,
  required,
}: XFormSlugProps) {
  const field = useXField<string | null>(name);
  const source = useXField<string | null>(from);

  // Whether the user has taken manual control. Distinct from "this record
  // already has a slug", which is what `locked` used to be seeded from — a
  // useState initialiser runs on the FIRST render, and inside XFormSheet that
  // is before the dialog's seeding effect has written the opened row. The field
  // was therefore still empty, the component decided it was unlocked, and the
  // next render overwrote a hand-edited slug with one derived from the title.
  const [manuallyUnlocked, setManuallyUnlocked] = useState(false);
  const lastAppliedRef = useRef<string | null>(null);

  const sourceText = typeof source.value === "string" ? source.value : "";
  const derived = slugify(sourceText);

  // Locked when the field holds a value this component did not derive — a slug
  // loaded with an existing record, or one the user typed. Comparing against
  // `lastAppliedRef` is what separates those from the component's own output,
  // which would otherwise lock it after the first derived character.
  //
  // Recomputed every render rather than captured in a useState initialiser, so a
  // row seeded AFTER mount (which is what XFormSheet does) still locks.
  const locked = manuallyUnlocked
    ? false
    : Boolean(field.value) && field.value !== lastAppliedRef.current;

  // In an effect, not during render: writing to an ancestor's state while
  // rendering a child is what React forbids, and mutating the ref during render
  // meant a superseded write left the slug permanently detached from the title.
  useEffect(() => {
    if (locked || disabled || derived === lastAppliedRef.current) {
      return;
    }

    lastAppliedRef.current = derived;

    if (derived !== field.value) {
      field.setValue(derived);
    }
  }, [locked, disabled, derived, field]);

  const toggleLock = () => {
    const next = !locked;
    setManuallyUnlocked(!next);
    if (!next) {
      // Re-following: adopt the source immediately rather than waiting for the
      // next keystroke in it.
      lastAppliedRef.current = derived;
      field.setValueAndValidate(derived);
    }
  };

  return (
    <XInputBox
      className={className}
      description={description}
      disabled={disabled || field.processing}
      error={field.error}
      id={name}
      label={label}
      onBlur={field.validate}
      onChange={(next) => {
        // Typing takes ownership: the value then differs from what this
        // component last derived, which locks it, and this cancels an explicit
        // unlock so the lock actually sticks.
        setManuallyUnlocked(false);
        field.setValue(next);
      }}
      placeholder={placeholder ?? derived}
      prefix={<Link2 className="size-4" />}
      required={required}
      suffix={
        <InputGroupButton
          aria-label={
            locked ? "Follow the title again" : "Stop following the title"
          }
          aria-pressed={locked}
          disabled={disabled}
          onClick={toggleLock}
          size="icon-xs"
          type="button"
        >
          {locked ? <Lock className="size-4" /> : <Unlock className="size-4" />}
        </InputGroupButton>
      }
      value={field.value ?? ""}
      wrapperClassName={wrapperClassName}
    />
  );
}
