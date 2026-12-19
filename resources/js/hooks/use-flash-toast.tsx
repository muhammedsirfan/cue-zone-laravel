import { router } from "@inertiajs/react";
import { useEffect } from "react";
import { toast } from "@/lib/toast";
import type { FlashToast } from "@/types/ui";

export function useFlashToast(): void {
  useEffect(
    () =>
      router.on("flash", (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
          return;
        }

        const { action } = data;

        toast[data.type](
          data.message,
          action
            ? {
                action: {
                  label: action.label,
                  onClick: () =>
                    action.method
                      ? router.visit(action.url, {
                          data: action.data,
                          method: action.method,
                          preserveScroll: true,
                        })
                      : router.visit(action.url),
                },
              }
            : undefined
        );
      }),
    []
  );
}
