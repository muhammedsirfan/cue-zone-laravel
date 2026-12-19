import { cn } from "cn";
import { Bell, X } from "lucide-react";
import { AnimatePresence, motion, useReducedMotion } from "motion/react";
import { useRef, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { useDirection } from "@/components/shadcn/ui/direction";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/shadcn/ui/sidebar";
import type { Nudge } from "@/components/x/nudges/nudge";
import { usePushNudge } from "@/components/x/push/push-nudge";
import { useInstallNudge } from "@/components/x/pwa/install-nudge";
import { useT } from "@/lib/i18n";

const SWIPE_THRESHOLD = 50;

function NudgeCard({ nudge }: { nudge: Nudge }) {
  const t = useT();
  const Icon = nudge.icon;

  return (
    <div className="bg-card flex flex-col gap-2 rounded-lg border p-3">
      <div className="flex items-center gap-2">
        <Icon className="text-muted-foreground size-4 shrink-0" />
        <p className="min-w-0 flex-1 text-sm font-medium">{nudge.title}</p>
        <Button
          aria-label={t("ui.nudges.dismiss")}
          className="-me-1"
          onClick={nudge.dismiss}
          size="icon-xs"
          type="button"
          variant="ghost"
        >
          <X />
        </Button>
      </div>
      <p className="text-muted-foreground text-xs">{nudge.description}</p>
      {nudge.actions ? (
        <div className="flex flex-wrap gap-2">{nudge.actions}</div>
      ) : null}
    </div>
  );
}

function NudgeCarousel({ nudges }: { nudges: Nudge[] }) {
  const t = useT();
  const rtl = useDirection() === "rtl";
  const prefersReduced = useReducedMotion();
  const [index, setIndex] = useState(0);
  const slide = useRef(1);

  const current = Math.min(index, nudges.length - 1);
  const nudge = nudges[current];

  const show = (next: number) => {
    slide.current = next > current ? 1 : -1;
    setIndex(next);
  };

  const offset = prefersReduced ? 0 : 16;
  const travel = slide.current * (rtl ? -1 : 1) * offset;

  return (
    <section
      aria-label={t("ui.nudges.region")}
      aria-roledescription="carousel"
      className="flex flex-col gap-2"
    >
      <AnimatePresence initial={false} mode="wait">
        <motion.div
          animate={{ opacity: 1, x: 0 }}
          drag={nudges.length > 1 ? "x" : false}
          dragConstraints={{ left: 0, right: 0 }}
          dragElastic={0.2}
          exit={{ opacity: 0, x: -travel }}
          initial={{ opacity: 0, x: travel }}
          key={nudge.id}
          onDragEnd={(_, info) => {
            if (Math.abs(info.offset.x) < SWIPE_THRESHOLD) {
              return;
            }

            const forward = rtl ? info.offset.x > 0 : info.offset.x < 0;
            const next = current + (forward ? 1 : -1);

            if (next >= 0 && next < nudges.length) {
              show(next);
            }
          }}
          transition={{ duration: prefersReduced ? 0 : 0.15, ease: "easeOut" }}
        >
          <NudgeCard nudge={nudge} />
        </motion.div>
      </AnimatePresence>

      {nudges.length > 1 ? (
        <div className="flex justify-center">
          {nudges.map((item, position) => (
            <button
              aria-current={position === current ? "true" : undefined}
              aria-label={t("ui.nudges.show", {
                current: position + 1,
                total: nudges.length,
              })}
              className={cn(
                "box-content size-1.5 rounded-full bg-clip-content p-1",
                position === current
                  ? "bg-foreground"
                  : "bg-muted-foreground/40"
              )}
              key={item.id}
              onClick={() => show(position)}
              type="button"
            />
          ))}
        </div>
      ) : null}
    </section>
  );
}

export function SidebarNudges() {
  const t = useT();
  const { isMobile, state } = useSidebar();
  const nudges = [useInstallNudge(), usePushNudge()].filter(
    (nudge): nudge is Nudge => nudge !== null
  );

  if (nudges.length === 0) {
    return null;
  }

  if (state === "collapsed" && !isMobile) {
    return (
      <SidebarMenu>
        <SidebarMenuItem>
          <Popover>
            <PopoverTrigger
              render={
                <SidebarMenuButton
                  aria-label={t("ui.nudges.open", { count: nudges.length })}
                  className="relative"
                />
              }
            >
              <Bell />
              <span className="bg-primary absolute end-1.5 top-1.5 size-2 rounded-full" />
            </PopoverTrigger>
            <PopoverContent align="end" className="w-64" side="inline-end">
              {nudges.map((nudge) => (
                <NudgeCard key={nudge.id} nudge={nudge} />
              ))}
            </PopoverContent>
          </Popover>
        </SidebarMenuItem>
      </SidebarMenu>
    );
  }

  return <NudgeCarousel nudges={nudges} />;
}
