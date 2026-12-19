import { router } from "@inertiajs/react";
import { Bookmark, Check, MoreHorizontal, Users } from "lucide-react";
import { useState } from "react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/shadcn/ui/alert-dialog";
import { Button } from "@/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { useXFormSheet } from "@/components/x/form/x-form-sheet";
import { destroy, update } from "@/generated/routes/table-views";
import { SaveViewSheet, type SaveViewValues } from "./save-view-sheet";
import type { SavedView, SavedViewState } from "./x-data-table-type";

type UrlState = Pick<SavedViewState, "filter" | "perPage" | "sort" | "tab">;

/** PHP encodes an empty map as `[]`, so a stored view can hand back either. */
function asMap<V>(value: Record<string, V> | undefined): Record<string, V> {
  return value && !Array.isArray(value) ? value : {};
}

function canonicalValue(value: string | string[]): string {
  return (Array.isArray(value) ? [...value] : [value]).sort().join("\u0000");
}

function canonicalMap(map: Record<string, string | string[]> | undefined) {
  return Object.entries(asMap(map))
    .map(([key, value]) => `${key}=${canonicalValue(value)}`)
    .sort()
    .join("\u0001");
}

/**
 * Whether the URL holds exactly what a view stores. Key order and the order of
 * a list's values do not matter. A view with no page size matches any.
 */
export function viewMatches(
  view: Partial<UrlState>,
  current: UrlState
): boolean {
  return (
    canonicalMap(view.filter) === canonicalMap(current.filter) &&
    canonicalMap(view.tab) === canonicalMap(current.tab) &&
    (view.sort ?? null) === (current.sort ?? null) &&
    (typeof view.perPage !== "number" || view.perPage === current.perPage)
  );
}

type XTableViewsProps = {
  /** `undefined` when the table did not opt in to saved views. */
  views: SavedView[] | undefined;
  tableKey: string;
  currentState: SavedViewState;
  onApply: (view: SavedView) => void;
};

const VISIT = { preserveScroll: true, preserveState: true } as const;

type ViewRowProps = {
  view: SavedView;
  isActive: boolean;
  currentState: SavedViewState;
  onApply: (view: SavedView) => void;
  onRename: (view: SavedView) => void;
  onDelete: (view: SavedView) => void;
};

function ViewRow({
  view,
  isActive,
  currentState,
  onApply,
  onRename,
  onDelete,
}: ViewRowProps) {
  return (
    <div className="flex items-center gap-0.5">
      <Button
        aria-current={isActive ? "true" : undefined}
        className="min-w-0 flex-1 justify-start"
        onClick={() => onApply(view)}
        variant="ghost"
      >
        <Check
          aria-hidden
          className={isActive ? "size-4" : "size-4 opacity-0"}
        />
        <span className="truncate">{view.name}</span>
        {view.shared && view.mine && (
          <Users
            aria-hidden
            className="text-muted-foreground ms-auto size-3.5"
          />
        )}
      </Button>
      {view.mine && (
        <DropdownMenu>
          <DropdownMenuTrigger
            render={
              <Button
                aria-label={`Actions for view ${view.name}`}
                size="icon"
                variant="ghost"
              />
            }
          >
            <MoreHorizontal className="size-4" />
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuItem onClick={() => onRename(view)}>
              Rename…
            </DropdownMenuItem>
            <DropdownMenuItem
              onClick={() =>
                router.patch(
                  update(view.uuid).url,
                  { is_shared: !view.shared },
                  VISIT
                )
              }
            >
              {view.shared ? "Unshare" : "Share"}
            </DropdownMenuItem>
            <DropdownMenuItem
              onClick={() =>
                router.patch(
                  update(view.uuid).url,
                  { state: currentState },
                  VISIT
                )
              }
            >
              Update with current
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem
              onClick={() => onDelete(view)}
              variant="destructive"
            >
              Delete
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      )}
    </div>
  );
}

export function XTableViews({
  views,
  tableKey,
  currentState,
  onApply,
}: XTableViewsProps) {
  const [open, setOpen] = useState(false);
  const [chosen, setChosen] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<SavedView | null>(null);
  const { openSheet, sheet } = useXFormSheet<SaveViewValues>();

  if (views === undefined) {
    return null;
  }

  const chosenView = views.find((view) => view.uuid === chosen);
  const active =
    chosenView ?? views.find((view) => viewMatches(view.state, currentState));
  const modified =
    chosenView !== undefined && !viewMatches(chosenView.state, currentState);
  const mine = views.filter((view) => view.mine);
  const shared = views.filter((view) => !view.mine);

  const apply = (view: SavedView) => {
    setChosen(view.uuid);
    setOpen(false);
    onApply(view);
  };

  const rename = (view: SavedView) => {
    setOpen(false);
    openSheet({ is_shared: view.shared, name: view.name, uuid: view.uuid });
  };

  const renderGroup = (label: string, group: SavedView[]) =>
    group.length > 0 && (
      <fieldset className="m-0 flex min-w-0 flex-col gap-0.5 border-0 p-0">
        <legend className="text-muted-foreground px-2 py-1 text-xs">
          {label}
        </legend>
        {group.map((view) => (
          <ViewRow
            currentState={currentState}
            isActive={active?.uuid === view.uuid}
            key={view.uuid}
            onApply={apply}
            onDelete={(target) => {
              setOpen(false);
              setDeleting(target);
            }}
            onRename={rename}
            view={view}
          />
        ))}
      </fieldset>
    );

  return (
    <>
      <div className="shrink-0" data-slot="data-table-views">
        <Popover onOpenChange={setOpen} open={open}>
          <PopoverTrigger
            render={
              <Button
                aria-label={active ? `View: ${active.name}` : "Views"}
                variant="outline"
              />
            }
          >
            <Bookmark aria-hidden className="size-4" />
            <span className="max-w-40 truncate">{active?.name ?? "Views"}</span>
            {modified && (
              <span
                aria-hidden
                className="bg-primary size-1.5 rounded-full"
                data-slot="views-modified-dot"
              />
            )}
          </PopoverTrigger>
          <PopoverContent
            align="end"
            aria-label="Saved views"
            className="w-72 gap-1 p-1.5"
          >
            {modified && chosenView && (
              <div className="flex items-center justify-between gap-2 border-b px-2 pb-1.5">
                <span className="text-muted-foreground text-xs">Modified</span>
                {chosenView.mine && (
                  <Button
                    onClick={() =>
                      router.patch(
                        update(chosenView.uuid).url,
                        { state: currentState },
                        VISIT
                      )
                    }
                    size="sm"
                    variant="secondary"
                  >
                    Update view
                  </Button>
                )}
              </div>
            )}
            {views.length === 0 && (
              <p className="text-muted-foreground px-2 py-3 text-sm">
                No saved views yet.
              </p>
            )}
            {renderGroup("My views", mine)}
            {renderGroup("Shared views", shared)}
            <Button
              className="justify-start"
              onClick={() => {
                setOpen(false);
                openSheet({ is_shared: false, name: "" });
              }}
              variant="ghost"
            >
              Save current view…
            </Button>
          </PopoverContent>
        </Popover>
      </div>

      <SaveViewSheet sheet={sheet} state={currentState} tableKey={tableKey} />

      <AlertDialog
        onOpenChange={(next) => !next && setDeleting(null)}
        open={deleting !== null}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete {deleting?.name}?</AlertDialogTitle>
            <AlertDialogDescription>
              {deleting?.shared ? "Everyone it is shared with loses it. " : ""}
              This cannot be undone.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              onClick={() => {
                if (deleting) {
                  router.delete(destroy(deleting.uuid).url, VISIT);
                }
              }}
              variant="destructive"
            >
              Delete view
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}
