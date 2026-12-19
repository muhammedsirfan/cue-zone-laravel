import { router } from "@inertiajs/react";
import {
  type ReactNode,
  useCallback,
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
} from "react";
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
import { cancelTrailReset } from "@/lib/navigation-trail";
import { useHistoryBlocker } from "./use-history-blocker";
import type { XFormLabels } from "./use-x-form-labels";

type Pending =
  | { kind: "back" }
  | { kind: "visit"; url: string; options: Record<string, unknown> };

/**
 * The dirty guards mounted now, oldest first. Only the first one, the leader, asks about a visit and holds the
 * history sentinel, so two dirty forms on one page show one dialog and leave one history entry behind.
 */
const activeGuards: object[] = [];
const guardListeners = new Set<() => void>();

/** The visit a confirmed Leave re-issues, which every guard lets through until it finishes or is cancelled. */
let allowedVisitUrl: string | null = null;

function emitGuards(): void {
  for (const listener of guardListeners) {
    listener();
  }
}

function subscribeGuards(listener: () => void): () => void {
  guardListeners.add(listener);
  return () => guardListeners.delete(listener);
}

function currentLeader(): object | null {
  return activeGuards[0] ?? null;
}

function isCurrentPage(url: URL): boolean {
  return (
    url.origin + url.pathname + url.search ===
    window.location.origin + window.location.pathname + window.location.search
  );
}

/**
 * Asks before a dirty form is left by any route: an Inertia link, the
 * browser's Back button, or a reload. Returns the dialog to render.
 */
export function useNavigationGuard(
  isDirty: boolean,
  { enabled, labels }: { enabled: boolean; labels: XFormLabels }
): ReactNode {
  const active = enabled && isDirty;
  const [pending, setPending] = useState<Pending | null>(null);
  const pendingRef = useRef<Pending | null>(null);
  const setPendingNav = useCallback((next: Pending | null) => {
    pendingRef.current = next;
    setPending(next);
  }, []);
  const bypass = useRef(false);
  const token = useRef({}).current;
  const leader = useSyncExternalStore(
    subscribeGuards,
    currentLeader,
    currentLeader
  );
  const blocker = useHistoryBlocker(active && leader === token, () =>
    setPendingNav({ kind: "back" })
  );

  useEffect(() => {
    if (!active) {
      return;
    }
    bypass.current = false;
    activeGuards.push(token);
    emitGuards();
    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = labels.unsavedChanges;
    };
    window.addEventListener("beforeunload", onBeforeUnload);
    const off = router.on("before", (event) => {
      const { visit } = event.detail;
      if (
        bypass.current ||
        allowedVisitUrl === visit.url.href ||
        activeGuards[0] !== token ||
        visit.method !== "get" ||
        visit.prefetch ||
        visit.only.length > 0 ||
        visit.except.length > 0 ||
        (visit.preserveState === true && isCurrentPage(visit.url))
      ) {
        return;
      }
      const { url, ...options } = visit;
      event.preventDefault();
      setPendingNav({
        kind: "visit",
        options,
        url: url.href,
      });
    });

    return () => {
      window.removeEventListener("beforeunload", onBeforeUnload);
      off();
      activeGuards.splice(activeGuards.indexOf(token), 1);
      if (activeGuards.length === 0) {
        allowedVisitUrl = null;
      }
      emitGuards();
    };
  }, [active, labels.unsavedChanges, setPendingNav, token]);

  const resetBypass = () => {
    bypass.current = false;
    allowedVisitUrl = null;
  };

  const stay = () => {
    const { current } = pendingRef;
    if (!current) {
      return;
    }
    if (current.kind === "back") {
      blocker.stay();
    } else {
      cancelTrailReset();
    }
    setPendingNav(null);
  };

  const leave = () => {
    const { current } = pendingRef;
    setPendingNav(null);
    if (current?.kind === "back") {
      blocker.leave();
      return;
    }
    if (current?.kind === "visit") {
      blocker.leaveByVisit((replace) => {
        bypass.current = true;
        allowedVisitUrl = current.url;
        router.visit(current.url, {
          ...current.options,
          onCancel: resetBypass,
          onFinish: resetBypass,
          replace,
        });
      });
    }
  };

  return (
    <AlertDialog
      onOpenChange={(isOpen) => !isOpen && stay()}
      open={pending !== null}
    >
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>{labels.leaveTitle}</AlertDialogTitle>
          <AlertDialogDescription>
            {labels.leaveDescription}
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel onClick={stay}>{labels.stay}</AlertDialogCancel>
          <AlertDialogAction onClick={leave} variant="destructive">
            {labels.leave}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
