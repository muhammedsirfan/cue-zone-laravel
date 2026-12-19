import { cn } from "cn";
import { Check, ChevronsUpDown } from "lucide-react";
import { type Ref, useState } from "react";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/shadcn/ui/command";
import {
  InputGroup,
  InputGroupAddon,
  InputGroupButton,
  InputGroupInput,
} from "@/components/shadcn/ui/input-group";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { fieldDescribedBy, fieldSurface, XField } from "./x-field";

export type XPhoneProps = {
  label?: string;
  description?: string;
  required?: boolean;
  error?: string;
  disabled?: boolean;
  codeValue?: string;
  numberValue?: string;
  onCodeChange?: (value: string) => void;
  onNumberChange?: (value: string) => void;
  /** Fired when the number input loses focus (used to trigger validation). */
  onNumberBlur?: () => void;
  codeId?: string;
  numberId?: string;
  numberPlaceholder?: string;
  numberRef?: Ref<HTMLInputElement>;
  codeClassName?: string;
  numberClassName?: string;
  wrapperClassName?: string;
};

const phoneCodes = [
  { code: "+1", country: "US/CA" },
  { code: "+44", country: "UK" },
  { code: "+91", country: "IN" },
  { code: "+33", country: "FR" },
  { code: "+49", country: "DE" },
  { code: "+86", country: "CN" },
  { code: "+81", country: "JP" },
  { code: "+61", country: "AU" },
  { code: "+55", country: "BR" },
  { code: "+7", country: "RU" },
  { code: "+971", country: "AE" },
  { code: "+966", country: "SA" },
  { code: "+20", country: "EG" },
  { code: "+27", country: "ZA" },
];

/**
 * Standalone controlled phone input: a country-code combobox and the number
 * field share a single `InputGroup`. Both parts are controlled separately
 * (`codeValue`/`numberValue`). Use directly or via `XFormPhone`.
 */
export function XPhone({
  label,
  description,
  required,
  error,
  disabled,
  codeValue,
  numberValue,
  onCodeChange,
  onNumberChange,
  onNumberBlur,
  codeId,
  numberId,
  numberPlaceholder = "Enter phone number...",
  numberRef,
  codeClassName,
  numberClassName,
  wrapperClassName,
}: XPhoneProps) {
  const [open, setOpen] = useState(false);
  const selected = phoneCodes.find((item) => item.code === codeValue);

  return (
    <XField
      className={wrapperClassName}
      description={description}
      error={error}
      htmlFor={numberId}
      label={label}
      required={required}
    >
      {/* `fieldSurface` is applied explicitly rather than inherited from the
          registry — see the comment on it in x-field.tsx. */}
      <InputGroup className={fieldSurface}>
        <InputGroupAddon align="inline-start">
          <Popover onOpenChange={setOpen} open={open}>
            <PopoverTrigger
              render={
                <InputGroupButton
                  aria-expanded={open}
                  aria-label="Country code"
                  className={cn("text-foreground font-medium", codeClassName)}
                  disabled={disabled}
                  id={codeId}
                  role="combobox"
                />
              }
            >
              {selected ? selected.code : "Code"}
              <ChevronsUpDown className="size-3 shrink-0 opacity-50" />
            </PopoverTrigger>
            <PopoverContent align="start" className="w-56 p-0">
              <Command>
                <CommandInput placeholder="Search phone codes..." />
                <CommandList>
                  <CommandEmpty>No phone code found.</CommandEmpty>
                  <CommandGroup>
                    {phoneCodes.map((item) => (
                      <CommandItem
                        key={item.code}
                        onSelect={() => {
                          onCodeChange?.(item.code);
                          setOpen(false);
                        }}
                        value={`${item.code} ${item.country}`}
                      >
                        <Check
                          className={cn(
                            "me-2 h-4 w-4",
                            codeValue === item.code
                              ? "opacity-100"
                              : "opacity-0"
                          )}
                        />
                        {item.code} ({item.country})
                      </CommandItem>
                    ))}
                  </CommandGroup>
                </CommandList>
              </Command>
            </PopoverContent>
          </Popover>
          <div aria-hidden="true" className="bg-border h-4 w-px" />
        </InputGroupAddon>
        <InputGroupInput
          aria-describedby={fieldDescribedBy({
            description,
            error,
            id: numberId,
          })}
          aria-invalid={Boolean(error)}
          aria-required={required || undefined}
          className={numberClassName}
          dir="ltr"
          disabled={disabled}
          id={numberId}
          inputMode="tel"
          onBlur={() => onNumberBlur?.()}
          onChange={(event) => onNumberChange?.(event.target.value)}
          placeholder={numberPlaceholder}
          ref={numberRef}
          type="tel"
          value={numberValue ?? ""}
        />
      </InputGroup>
    </XField>
  );
}
