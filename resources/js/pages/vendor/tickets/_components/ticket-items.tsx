import { router } from "@inertiajs/react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import itemRoutes from "@/generated/routes/vendor/tickets/items";
import { ItemFields, type ItemValues, NEW_ITEM } from "./item-fields";

export type Item = {
  uuid: string;
  position: number;
  item_type: string;
  brand: string | null;
  model: string | null;
  identifier: string | null;
  accessories: string[];
  condition_notes: string | null;
  problem: string | null;
  label: string;
};

type SheetValues = { item: ItemValues; version: number };

const toValues = (item: Item): ItemValues => ({
  accessories: item.accessories,
  brand: item.brand ?? "",
  condition_notes: item.condition_notes ?? "",
  identifier: item.identifier ?? "",
  item_type: item.item_type,
  model: item.model ?? "",
  problem: item.problem ?? "",
});

/** What the customer brought in; editable until the repair starts. */
export function TicketItems({
  ticketUuid,
  version,
  items,
  identifierLabel,
  canEdit,
  canRemove,
  maxItems = 10,
}: {
  ticketUuid: string;
  version: number;
  items: Item[];
  identifierLabel: string;
  canEdit: boolean;
  canRemove: boolean;
  maxItems?: number;
}) {
  const { openSheet, sheet } = useXFormSheet<SheetValues>();
  const [editing, setEditing] = useState<string | null>(null);

  const open = (item: Item | null) => {
    setEditing(item?.uuid ?? null);
    openSheet({ item: item ? toValues(item) : { ...NEW_ITEM }, version });
  };

  const remove = (item: Item) => {
    router.delete(itemRoutes.destroy.url([ticketUuid, item.uuid]), {
      data: { version },
      preserveScroll: true,
    });
  };

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <CardTitle>Items</CardTitle>
        {canEdit && items.length < maxItems && (
          <Button onClick={() => open(null)} size="sm" variant="outline">
            Add item
          </Button>
        )}
      </CardHeader>
      <CardContent className="flex flex-col divide-y text-sm">
        {items.map((item) => (
          <div className="flex flex-col gap-1 py-3 first:pt-0" key={item.uuid}>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="font-medium">{item.label}</p>
              {(canEdit || canRemove) && (
                <div className="flex gap-1">
                  {canEdit && (
                    <Button onClick={() => open(item)} size="sm" variant="ghost">
                      Edit
                    </Button>
                  )}
                  {canRemove && items.length > 1 && (
                    <Button
                      onClick={() => remove(item)}
                      size="sm"
                      variant="ghost"
                    >
                      Remove
                    </Button>
                  )}
                </div>
              )}
            </div>
            {item.identifier && (
              <p className="text-muted-foreground">
                {identifierLabel}: {item.identifier}
              </p>
            )}
            {item.problem && (
              <p className="whitespace-pre-line">{item.problem}</p>
            )}
            {item.condition_notes && (
              <p className="text-muted-foreground whitespace-pre-line">
                Condition: {item.condition_notes}
              </p>
            )}
            {item.accessories.length > 0 && (
              <p className="text-muted-foreground">
                With: {item.accessories.join(", ")}
              </p>
            )}
          </div>
        ))}
      </CardContent>

      <XFormSheet
        action={
          editing
            ? itemRoutes.update.url([ticketUuid, editing])
            : itemRoutes.store.url(ticketUuid)
        }
        method={editing ? "put" : "post"}
        sheet={sheet}
        title={editing ? "Edit item" : "Add item"}
      >
        <div className="col-span-full">
          <ItemFields identifierLabel={identifierLabel} prefix="item" />
        </div>
      </XFormSheet>
    </Card>
  );
}
