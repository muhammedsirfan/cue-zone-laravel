import { Checkbox as CheckboxPrimitive } from "@base-ui/react/checkbox";
import { cn } from "cn";
import { CheckIcon, MinusIcon, Shield } from "lucide-react";
import { useMemo, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/shadcn/ui/tooltip";
import { useIsMobile } from "@/hooks/use-mobile";

export type PermissionAction = {
  action: string;
  label: string;
  description: string;
  kind: string;
};

export type PermissionGroup = {
  label: string;
  entities: {
    key: string;
    label: string;
    description: string;
    actions: { action: string; name: string; id: number }[];
  }[];
};

type PermissionMatrixProps = {
  groups: PermissionGroup[];
  actions: PermissionAction[];
  selected: number[];
  onChange: (next: number[]) => void;
  /** Ids shown checked and disabled: a built-in role's fixed permissions. */
  lockedIds?: number[];
};

type Entity = PermissionGroup["entities"][number];

const LEGEND_STORAGE_KEY = "permission-legend-collapsed";

function readLegendCollapsed(): boolean {
  try {
    return localStorage.getItem(LEGEND_STORAGE_KEY) === "1";
  } catch {
    return false;
  }
}

function writeLegendCollapsed(collapsed: boolean): boolean {
  try {
    localStorage.setItem(LEGEND_STORAGE_KEY, collapsed ? "1" : "0");
    return true;
  } catch {
    return false;
  }
}

function MatrixCheckbox({
  ariaLabel,
  checked,
  disabled = false,
  expandTouchTarget = false,
  indeterminate = false,
  onCheckedChange,
}: {
  ariaLabel: string;
  checked: boolean;
  disabled?: boolean;
  expandTouchTarget?: boolean;
  indeterminate?: boolean;
  onCheckedChange: (checked: boolean) => void;
}) {
  return (
    <CheckboxPrimitive.Root
      aria-label={ariaLabel}
      checked={checked}
      className={cn(
        "border-input relative flex size-4 shrink-0 items-center justify-center rounded-[4px] border transition-shadow outline-none pointer-coarse:size-6",
        "focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-3",
        "data-checked:border-primary data-checked:bg-primary data-checked:text-primary-foreground",
        "data-indeterminate:border-primary data-indeterminate:bg-primary data-indeterminate:text-primary-foreground",
        "data-disabled:cursor-not-allowed data-disabled:opacity-50",
        "dark:bg-input/30 dark:data-checked:bg-primary",
        expandTouchTarget &&
          "pointer-coarse:after:absolute pointer-coarse:after:-inset-2.5 pointer-coarse:after:content-['']"
      )}
      disabled={disabled}
      indeterminate={indeterminate}
      onCheckedChange={(value) => onCheckedChange(Boolean(value))}
    >
      <CheckboxPrimitive.Indicator className="grid place-content-center text-current [&>svg]:size-3.5">
        {indeterminate ? <MinusIcon /> : <CheckIcon />}
      </CheckboxPrimitive.Indicator>
    </CheckboxPrimitive.Root>
  );
}

function PermissionLegend({ actions }: { actions: PermissionAction[] }) {
  const [collapsed, setCollapsed] = useState(readLegendCollapsed);
  const kinds = [...new Set(actions.map((action) => action.kind))];

  const toggle = () => {
    setCollapsed(!collapsed);
    writeLegendCollapsed(!collapsed);
  };

  return (
    <section
      aria-label="What each permission allows"
      className="bg-muted/30 rounded-lg border p-3"
    >
      <div className="flex items-center justify-between gap-2">
        <p className="text-sm font-medium">What each permission allows</p>
        <Button
          aria-expanded={!collapsed}
          onClick={toggle}
          size="sm"
          type="button"
          variant="ghost"
        >
          {collapsed ? "Show" : "Hide"}
        </Button>
      </div>
      {collapsed ? null : (
        <div className="mt-2 grid gap-4 sm:grid-cols-2">
          {kinds.map((kind) => (
            <div key={kind}>
              <p className="text-muted-foreground mb-1 text-xs font-medium tracking-wide uppercase">
                {kind}
              </p>
              <dl className="space-y-1.5">
                {actions
                  .filter((action) => action.kind === kind)
                  .map((action) => (
                    <div
                      className="flex flex-col gap-0.5 sm:flex-row sm:gap-2"
                      key={action.action}
                    >
                      <dt className="text-sm font-medium sm:w-24 sm:shrink-0">
                        {action.label}
                      </dt>
                      <dd className="text-muted-foreground text-sm">
                        {action.description}
                      </dd>
                    </div>
                  ))}
              </dl>
            </div>
          ))}
        </div>
      )}
    </section>
  );
}

function ColumnHeader({ action }: { action: PermissionAction }) {
  return (
    <Tooltip>
      <TooltipTrigger
        render={
          <button
            className="focus-visible:ring-ring/50 rounded-sm font-medium outline-none focus-visible:ring-3 pointer-coarse:min-h-11"
            type="button"
          />
        }
      >
        {action.label}
      </TooltipTrigger>
      <TooltipContent role="tooltip">{action.description}</TooltipContent>
    </Tooltip>
  );
}

export function PermissionMatrix({
  groups,
  actions,
  selected,
  onChange,
  lockedIds = [],
}: PermissionMatrixProps) {
  const isMobile = useIsMobile(768);

  const lockedSet = useMemo(() => new Set(lockedIds), [lockedIds]);

  const selectedSet = useMemo(() => new Set(selected), [selected]);

  const allIds = useMemo(
    () =>
      groups.flatMap((group) =>
        group.entities.flatMap((entity) =>
          entity.actions.map((action) => action.id)
        )
      ),
    [groups]
  );

  const setMany = (ids: number[], checked: boolean) => {
    const next = new Set(selected);
    for (const id of ids) {
      if (lockedSet.has(id)) {
        continue;
      }
      if (checked) {
        next.add(id);
      } else {
        next.delete(id);
      }
    }
    onChange([...next]);
  };

  const stateOf = (ids: number[]) => {
    const count = ids.filter((id) => selectedSet.has(id)).length;
    return {
      checked: ids.length > 0 && count === ids.length,
      disabled: ids.length > 0 && ids.every((id) => lockedSet.has(id)),
      indeterminate: count > 0 && count < ids.length,
    };
  };

  const entityIds = (entity: Entity): number[] =>
    entity.actions.map((action) => action.id);

  const groupIds = (group: PermissionGroup): number[] =>
    group.entities.flatMap(entityIds);

  const actionById = useMemo(
    () => new Map(actions.map((action) => [action.action, action])),
    [actions]
  );

  const kindOrder = useMemo(
    () => [...new Set(actions.map((action) => action.kind))],
    [actions]
  );

  const columns = useMemo(() => {
    const used = new Set(
      groups.flatMap((group) =>
        group.entities.flatMap((entity) =>
          entity.actions.map((action) => action.action)
        )
      )
    );
    return actions
      .filter((action) => used.has(action.action))
      .sort((a, b) => kindOrder.indexOf(a.kind) - kindOrder.indexOf(b.kind));
  }, [actions, groups, kindOrder]);

  const renderGroupTable = (group: PermissionGroup) => {
    const kinds = kindOrder.filter((kind) =>
      columns.some((column) => column.kind === kind)
    );

    return (
      <div className="w-full overflow-x-auto rounded-md border">
        <Table className="table-fixed">
          <colgroup>
            <col className="w-72" />
            {columns.map((column) => (
              <col className="w-28" key={column.action} />
            ))}
          </colgroup>
          <TableHeader>
            <TableRow className="bg-muted/50 hover:bg-muted/50">
              <TableHead className="bg-muted sticky start-0 z-10" />
              {kinds.map((kind) => (
                <TableHead
                  className="border-s text-center"
                  colSpan={columns.filter((c) => c.kind === kind).length}
                  key={kind}
                >
                  {kind}
                </TableHead>
              ))}
            </TableRow>
            <TableRow className="bg-muted/50 hover:bg-muted/50">
              <TableHead className="bg-muted sticky start-0 z-10 min-w-56">
                Module
              </TableHead>
              {columns.map((column) => {
                const ids = group.entities.flatMap((entity) =>
                  entity.actions
                    .filter((action) => action.action === column.action)
                    .map((action) => action.id)
                );
                return (
                  <TableHead className="text-center" key={column.action}>
                    <div className="flex items-center justify-center gap-2 p-2">
                      <ColumnHeader action={column} />
                      {ids.length > 0 && (
                        <MatrixCheckbox
                          ariaLabel={`Select all ${column.label} permissions in ${group.label}`}
                          {...stateOf(ids)}
                          onCheckedChange={(checked) => setMany(ids, checked)}
                        />
                      )}
                    </div>
                  </TableHead>
                );
              })}
            </TableRow>
          </TableHeader>
          <TableBody>
            {group.entities.map((entity) => {
              const ids = entityIds(entity);
              return (
                <TableRow key={entity.key}>
                  <TableCell className="bg-background sticky start-0 z-10">
                    <div className="flex items-start gap-2">
                      <MatrixCheckbox
                        ariaLabel={`Select all ${entity.label} permissions`}
                        {...stateOf(ids)}
                        onCheckedChange={(checked) => setMany(ids, checked)}
                      />
                      <div className="min-w-0">
                        <p className="font-medium">{entity.label}</p>
                        <p className="text-muted-foreground text-xs">
                          {entity.description}
                        </p>
                      </div>
                    </div>
                  </TableCell>
                  {columns.map((column) => {
                    const cell = entity.actions.find(
                      (action) => action.action === column.action
                    );
                    return (
                      <TableCell className="text-center" key={column.action}>
                        {cell === undefined ? (
                          <span className="text-muted-foreground/40">—</span>
                        ) : (
                          <div className="flex justify-center">
                            <MatrixCheckbox
                              ariaLabel={`${column.label} ${entity.label}`}
                              checked={selectedSet.has(cell.id)}
                              disabled={lockedSet.has(cell.id)}
                              onCheckedChange={(checked) =>
                                setMany([cell.id], checked)
                              }
                            />
                          </div>
                        )}
                      </TableCell>
                    );
                  })}
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </div>
    );
  };

  const renderGroupCards = (group: PermissionGroup) => (
    <div className="space-y-3">
      {group.entities.map((entity) => (
        <fieldset
          aria-label={entity.label}
          className="min-w-0 space-y-3 rounded-lg border p-3"
          key={entity.key}
        >
          <div>
            <p className="font-medium">{entity.label}</p>
            <p className="text-muted-foreground text-xs">
              {entity.description}
            </p>
          </div>
          {kindOrder.map((kind) => {
            const items = entity.actions.filter(
              (action) => actionById.get(action.action)?.kind === kind
            );
            if (items.length === 0) {
              return null;
            }
            return (
              <div key={kind}>
                <p className="text-muted-foreground mb-1 text-xs font-medium tracking-wide uppercase">
                  {kind}
                </p>
                <div className="grid grid-cols-2 gap-x-3">
                  {items.map((item) => {
                    const label = actionById.get(item.action)?.label ?? "";
                    return (
                      // biome-ignore lint/a11y/useKeyWithClickEvents: the checkbox inside is the keyboard control; the row only widens the tap target
                      // biome-ignore lint/a11y/noStaticElementInteractions: same
                      <div
                        className="flex min-h-11 cursor-pointer items-center gap-2 text-sm"
                        key={item.id}
                        onClick={(event) => {
                          if (
                            (event.target as HTMLElement).closest(
                              '[role="checkbox"]'
                            )
                          ) {
                            return;
                          }
                          setMany([item.id], !selectedSet.has(item.id));
                        }}
                      >
                        <MatrixCheckbox
                          ariaLabel={`${label} ${entity.label}`}
                          checked={selectedSet.has(item.id)}
                          disabled={lockedSet.has(item.id)}
                          onCheckedChange={(checked) =>
                            setMany([item.id], checked)
                          }
                        />
                        <span aria-hidden="true">{label}</span>
                      </div>
                    );
                  })}
                </div>
              </div>
            );
          })}
        </fieldset>
      ))}
    </div>
  );

  return (
    <div className="col-span-full space-y-4">
      <div className="flex items-center justify-between gap-2">
        <div className="flex items-center gap-2">
          <Shield className="text-primary h-5 w-5" />
          <h3 className="text-base font-semibold">Assign Permissions</h3>
        </div>
        <div className="flex items-center gap-3">
          {allIds.length > 0 && (
            <MatrixCheckbox
              ariaLabel="Select all permissions"
              expandTouchTarget
              {...stateOf(allIds)}
              onCheckedChange={(checked) => setMany(allIds, checked)}
            />
          )}
          <span className="text-muted-foreground text-xs">
            {selected.length} of {allIds.length} selected
          </span>
        </div>
      </div>

      {groups.length === 0 ? (
        <div className="text-muted-foreground rounded-md border border-dashed p-6 text-center text-sm">
          You have no permissions available to delegate.
        </div>
      ) : (
        <>
          <PermissionLegend actions={actions} />
          {groups.map((group) => {
            const ids = groupIds(group);
            return (
              <div className="space-y-2" key={group.label}>
                <div className="flex items-center gap-2">
                  <MatrixCheckbox
                    ariaLabel={`Select all ${group.label} permissions`}
                    expandTouchTarget
                    {...stateOf(ids)}
                    onCheckedChange={(checked) => setMany(ids, checked)}
                  />
                  <h3 className="text-sm font-semibold">{group.label}</h3>
                </div>
                {isMobile ? renderGroupCards(group) : renderGroupTable(group)}
              </div>
            );
          })}
        </>
      )}
    </div>
  );
}
