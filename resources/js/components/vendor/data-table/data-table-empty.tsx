"use client";

import { Inbox, SearchX, Trash2 } from "lucide-react";
import type { ReactNode } from "react";
import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@/components/shadcn/ui/empty";

export type DataTableEmptyKind = "none" | "filtered" | "trash";

const ICONS = { filtered: SearchX, none: Inbox, trash: Trash2 } as const;

export function DataTableEmpty({
  kind,
  title,
  description,
  action,
}: {
  action?: ReactNode;
  description?: string;
  kind: DataTableEmptyKind;
  title: string;
}) {
  const Icon = ICONS[kind];

  return (
    <Empty className="py-10" data-slot="data-table-empty" role="status">
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <Icon aria-hidden />
        </EmptyMedia>
        <EmptyTitle>{title}</EmptyTitle>
        {description ? (
          <EmptyDescription>{description}</EmptyDescription>
        ) : null}
      </EmptyHeader>
      {action ? <EmptyContent>{action}</EmptyContent> : null}
    </Empty>
  );
}
