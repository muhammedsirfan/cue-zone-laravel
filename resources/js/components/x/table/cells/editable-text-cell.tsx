import { cn } from "cn";
import { Check, Pencil, X } from "lucide-react";
import { type KeyboardEvent, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Input } from "@/components/shadcn/ui/input";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { useCellEditable } from "./use-cell-editable";
import { useCellMutation } from "./use-cell-mutation";

export type EditableTextCellProps = {
  url: string;
  field: string;
  value: string;
  className?: string;
  placeholder?: string;
  type?: "text" | "number";
};

export function EditableTextCell({
  url,
  field,
  value,
  className,
  placeholder,
  type = "text",
}: EditableTextCellProps) {
  const mutation = useCellMutation<string>({ field, url, value });
  const editable = useCellEditable();
  const [isEditing, setIsEditing] = useState(false);
  const [draft, setDraft] = useState(value);

  const startEditing = () => {
    setDraft(mutation.value);
    setIsEditing(true);
  };

  const cancelEditing = () => {
    setDraft(mutation.value);
    setIsEditing(false);
  };

  const submit = async () => {
    if (draft === mutation.value) {
      setIsEditing(false);
      return;
    }

    await mutation.save(draft);
    setIsEditing(false);
  };

  const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === "Enter") {
      event.preventDefault();
      submit();
    }

    if (event.key === "Escape") {
      event.preventDefault();
      cancelEditing();
    }
  };

  if (isEditing) {
    return (
      <div
        className={cn("flex items-center gap-1", className)}
        data-density="compact"
      >
        <Input
          autoFocus
          disabled={!editable || mutation.processing}
          onChange={(event) => setDraft(event.target.value)}
          onKeyDown={handleKeyDown}
          placeholder={placeholder}
          type={type}
          value={draft}
        />
        {mutation.processing ? (
          <Spinner className="text-muted-foreground size-3.5 shrink-0" />
        ) : (
          <>
            <Button
              aria-label="Save"
              className="cursor-pointer"
              disabled={!editable || mutation.processing}
              onClick={() => submit()}
              size="icon-sm"
              type="button"
              variant="ghost"
            >
              <Check />
            </Button>
            <Button
              aria-label="Cancel"
              className="cursor-pointer"
              disabled={!editable || mutation.processing}
              onClick={cancelEditing}
              size="icon-sm"
              type="button"
              variant="ghost"
            >
              <X />
            </Button>
          </>
        )}
      </div>
    );
  }

  // Without the update permission the value still shows, but as plain text —
  // no edit affordance, no editor to open.
  if (!editable) {
    return (
      <span
        className={cn(
          "block p-2 py-1 wrap-break-word whitespace-normal",
          !mutation.value && "text-muted-foreground",
          className
        )}
      >
        {mutation.value || placeholder}
      </span>
    );
  }

  return (
    <button
      aria-label={`Edit ${field}`}
      className={cn(
        "group hover:bg-muted/50 flex w-auto max-w-100 cursor-pointer items-start gap-1 rounded-sm p-2 py-1 text-start",
        className
      )}
      onClick={startEditing}
      type="button"
    >
      <span
        className={cn(
          "wrap-break-word whitespace-normal",
          !mutation.value && "text-muted-foreground"
        )}
      >
        {mutation.value || placeholder}
      </span>
      <Pencil
        aria-hidden="true"
        className="text-muted-foreground mt-0.5 size-3 shrink-0 opacity-0 transition-opacity group-hover:opacity-100"
      />
    </button>
  );
}
