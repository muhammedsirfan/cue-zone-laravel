import { cn } from "cn";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";

interface DataTableSkeletonProps extends React.ComponentProps<"div"> {
  cellWidths?: string[];
  columnCount: number;
  filterCount?: number;
  layout?: "table" | "cards";
  rowCount?: number;
  shrinkZero?: boolean;
  withPagination?: boolean;
  withViewOptions?: boolean;
}

export function DataTableSkeleton({
  columnCount,
  rowCount = 10,
  filterCount = 0,
  layout = "table",
  cellWidths = ["auto"],
  withViewOptions = true,
  withPagination = true,
  shrinkZero = false,
  className,
  ...props
}: DataTableSkeletonProps) {
  const cozyCellWidths = Array.from(
    { length: columnCount },
    (_, index) => cellWidths[index % cellWidths.length] ?? "auto"
  );

  return (
    <div
      className={cn("flex w-full flex-col gap-2.5 overflow-auto", className)}
      {...props}
    >
      <div className="flex w-full items-center justify-between gap-2 overflow-auto p-1">
        <div className="flex flex-1 items-center gap-2">
          {filterCount > 0
            ? Array.from({ length: filterCount }).map((_, i) => (
                <Skeleton className="h-7 w-[4.5rem] border-dashed" key={i} />
              ))
            : null}
        </div>
        {withViewOptions ? (
          <Skeleton className="ms-auto h-7 w-[4.5rem]" />
        ) : null}
      </div>
      {layout === "cards" ? (
        <ul className="flex flex-col gap-2">
          {Array.from({ length: rowCount }).map((_, i) => (
            <li className="rounded-md border p-3" key={i}>
              <Skeleton className="h-5 w-2/3" />
              <div className="mt-3 grid grid-cols-2 gap-2">
                {Array.from({ length: Math.min(columnCount, 3) }).map(
                  (_, j) => (
                    <Skeleton className="h-4 w-full" key={j} />
                  )
                )}
              </div>
            </li>
          ))}
        </ul>
      ) : (
        <div className="rounded-md border">
          <Table>
            <TableHeader>
              {Array.from({ length: 1 }).map((_, i) => (
                <TableRow className="hover:bg-transparent" key={i}>
                  {Array.from({ length: columnCount }).map((_, j) => (
                    <TableHead
                      key={j}
                      style={{
                        minWidth: shrinkZero ? cozyCellWidths[j] : "auto",
                        width: cozyCellWidths[j],
                      }}
                    >
                      <Skeleton className="h-6 w-full" />
                    </TableHead>
                  ))}
                </TableRow>
              ))}
            </TableHeader>
            <TableBody>
              {Array.from({ length: rowCount }).map((_, i) => (
                <TableRow className="hover:bg-transparent" key={i}>
                  {Array.from({ length: columnCount }).map((_, j) => (
                    <TableCell
                      key={j}
                      style={{
                        minWidth: shrinkZero ? cozyCellWidths[j] : "auto",
                        width: cozyCellWidths[j],
                      }}
                    >
                      <Skeleton className="h-6 w-full" />
                    </TableCell>
                  ))}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      {withPagination ? (
        <div className="flex w-full items-center justify-between gap-4 overflow-auto p-1 sm:gap-8">
          <Skeleton className="h-7 w-40 shrink-0" />
          <div className="flex items-center gap-4 sm:gap-6 lg:gap-8">
            <div className="flex items-center gap-2">
              <Skeleton className="h-7 w-24" />
              <Skeleton className="h-7 w-[4.5rem]" />
            </div>
            <div className="flex items-center justify-center text-sm font-medium">
              <Skeleton className="h-7 w-20" />
            </div>
            <div className="flex items-center gap-2">
              <Skeleton className="hidden size-7 lg:block" />
              <Skeleton className="size-7" />
              <Skeleton className="size-7" />
              <Skeleton className="hidden size-7 lg:block" />
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
