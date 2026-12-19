import { cn } from "cn";
import { format, isValid, parseISO } from "date-fns";
import { CalendarIcon } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Calendar } from "@/components/shadcn/ui/calendar";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { formatDate } from "@/lib/datetime";
import { useCellEditable, useIsCardCell } from "./use-cell-editable";
import { useCellMutation } from "./use-cell-mutation";

const ISO_DATE_FORMAT = "yyyy-MM-dd";

export type DateCellProps = {
  url: string;
  field: string;
  value: string | null;
  placeholder?: string;
};

function parseIsoDate(value: string | null): Date | undefined {
  if (!value) {
    return;
  }

  const parsed = parseISO(value);

  return isValid(parsed) ? parsed : undefined;
}

export function DateCell({
  url,
  field,
  value,
  placeholder = "Pick a date",
}: DateCellProps) {
  const mutation = useCellMutation<string | null>({ field, url, value });
  const editable = useCellEditable();
  const inCard = useIsCardCell();
  const [open, setOpen] = useState(false);

  const selected = parseIsoDate(mutation.value);

  const handleSelect = (date?: Date) => {
    if (date) {
      mutation.save(format(date, ISO_DATE_FORMAT));
      setOpen(false);
    }
  };

  if (inCard) {
    return (
      <span className={cn(!selected && "text-muted-foreground")}>
        {formatDate(selected)}
      </span>
    );
  }

  return (
    <div className="w-full" data-density="compact">
      <Popover onOpenChange={setOpen} open={open}>
        <PopoverTrigger
          render={
            <Button
              aria-label={`Edit ${field}`}
              className={cn(
                "w-full cursor-pointer justify-start gap-1.5 font-normal",
                !selected && "text-muted-foreground"
              )}
              disabled={!editable || mutation.processing}
              variant="outline"
            />
          }
        >
          {mutation.processing ? (
            <Spinner className="size-3.5" />
          ) : (
            <CalendarIcon aria-hidden="true" />
          )}
          <span className="truncate">
            {selected ? formatDate(selected) : placeholder}
          </span>
        </PopoverTrigger>
        <PopoverContent className="w-auto p-0">
          <Calendar
            autoFocus
            mode="single"
            onSelect={handleSelect}
            selected={selected}
          />
        </PopoverContent>
      </Popover>
    </div>
  );
}
