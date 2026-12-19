import { cn } from "cn";
import { XIcon } from "lucide-react";
import { type ReactNode, type Ref, useCallback, useRef } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { useDirection } from "@/components/shadcn/ui/direction";
import { SheetClose, SheetContent } from "@/components/shadcn/ui/sheet";
import { useIsMobile } from "@/hooks/use-mobile";
import { useT } from "@/lib/i18n";

export type XSheetSize = "sm" | "md" | "lg" | "xl" | "full";

/** Widths on a desktop; a phone always gets the whole width. */
const WIDTHS: Record<XSheetSize, string> = {
  full: "data-[side=left]:sm:max-w-[min(96vw,1600px)] data-[side=right]:sm:max-w-[min(96vw,1600px)]",
  lg: "data-[side=left]:sm:max-w-3xl data-[side=right]:sm:max-w-3xl",
  md: "data-[side=left]:sm:max-w-xl data-[side=right]:sm:max-w-xl",
  sm: "data-[side=left]:sm:max-w-md data-[side=right]:sm:max-w-md",
  xl: "data-[side=left]:sm:max-w-5xl data-[side=right]:sm:max-w-5xl",
};

function assignRef<T>(ref: Ref<T> | undefined, node: T | null) {
  if (typeof ref === "function") {
    ref(node);
  } else if (ref) {
    ref.current = node;
  }
}

/**
 * Where create and edit happen without leaving the page: a panel from the
 * inline end on a desktop, sized to the form, and a sheet from the bottom on a
 * phone, where a side panel would be a sliver.
 *
 * On a phone the sheet itself takes focus, so opening it does not raise the
 * keyboard over the form, and the close button grows to a full touch target.
 *
 * Dialogs are kept for questions — "Delete this?" — not for work.
 */
export function XSheetContent({
  children,
  className,
  size = "md",
  showCloseButton = true,
  closeLabel,
  ref,
  ...props
}: Omit<
  React.ComponentProps<typeof SheetContent>,
  "side" | "initialFocus" | "showCloseButton"
> & {
  children: ReactNode;
  size?: XSheetSize;
  showCloseButton?: boolean;
  closeLabel?: string;
}) {
  const t = useT();
  const isMobile = useIsMobile(768);
  const direction = useDirection();
  let side: "bottom" | "left" | "right" = "right";
  if (isMobile) {
    side = "bottom";
  } else if (direction === "rtl") {
    side = "left";
  }
  const popupRef = useRef<HTMLDivElement | null>(null);
  const mergedRef = useCallback(
    (node: HTMLDivElement | null) => {
      popupRef.current = node;
      assignRef(ref, node);
    },
    [ref]
  );

  return (
    <SheetContent
      className={cn(
        "gap-0 p-0",
        isMobile
          ? "max-h-[92dvh] rounded-t-xl"
          : cn(
              "data-[side=left]:w-full data-[side=right]:w-full",
              WIDTHS[size]
            ),
        className
      )}
      initialFocus={isMobile ? popupRef : true}
      ref={mergedRef}
      showCloseButton={false}
      side={side}
      {...props}
    >
      {children}
      {showCloseButton && (
        <SheetClose
          aria-label={closeLabel ?? t("ui.shell.close")}
          render={
            <Button
              className={cn(
                "absolute",
                isMobile ? "end-1.5 top-1.5 size-11" : "end-3 top-3"
              )}
              size="icon-sm"
              variant="ghost"
            />
          }
        >
          <XIcon />
        </SheetClose>
      )}
    </SheetContent>
  );
}
