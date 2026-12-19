import { usePage } from "@inertiajs/react";
import { useState } from "react";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/shadcn/ui/select";
import { useT } from "@/lib/i18n";
import type { SharedData } from "@/types";

const DEFAULT = "default";

/** Each language in its own tongue, so a reader who cannot read the page can still find theirs. */
function nativeName(code: string): string {
  const tag = code.replace("_", "-");

  try {
    return new Intl.DisplayNames([tag], { type: "language" }).of(tag) ?? code;
  } catch {
    return code;
  }
}

/** Posts `locale`, empty for "Default"; renders nothing when the project lists a single language. */
export function LanguageField({ error }: { error?: string }) {
  const t = useT();
  const { auth, locales } = usePage<SharedData>().props;
  const [choice, setChoice] = useState(auth.user.locale ?? DEFAULT);

  if (locales.length < 2) {
    return null;
  }

  const items = {
    [DEFAULT]: t("ui.settings.language_default"),
    ...Object.fromEntries(locales.map((code) => [code, nativeName(code)])),
  };

  return (
    <Field data-invalid={error ? true : undefined}>
      <FieldLabel htmlFor="locale">{t("ui.settings.language")}</FieldLabel>
      <Select
        items={items}
        onValueChange={(value) => setChoice(value ?? DEFAULT)}
        value={choice}
      >
        <SelectTrigger aria-invalid={Boolean(error)} id="locale">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          {Object.entries(items).map(([code, name]) => (
            <SelectItem key={code} value={code}>
              {name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      <input
        name="locale"
        type="hidden"
        value={choice === DEFAULT ? "" : choice}
      />
      <FieldError>{error}</FieldError>
    </Field>
  );
}
