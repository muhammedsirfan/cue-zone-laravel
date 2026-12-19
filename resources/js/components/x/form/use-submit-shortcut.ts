import { useEffect, useRef } from "react";

type Entry = { current: () => void };

const stack: Entry[] = [];
let listening = false;

function onKeyDown(event: KeyboardEvent): void {
  if (
    event.repeat ||
    event.isComposing ||
    !(event.metaKey || event.ctrlKey) ||
    event.shiftKey ||
    event.altKey
  ) {
    return;
  }
  if (event.key.toLowerCase() !== "s") {
    return;
  }
  const top = stack.at(-1);
  if (!top) {
    return;
  }
  event.preventDefault();
  top.current();
}

/** ⌘/Ctrl+S submits the most recently activated form. */
export function useSubmitShortcut(submit: () => void, active: boolean): void {
  const entry = useRef<Entry>({ current: submit });
  entry.current.current = submit;

  useEffect(() => {
    if (!active) {
      return;
    }
    const item = entry.current;
    stack.push(item);
    if (!listening) {
      document.addEventListener("keydown", onKeyDown);
      listening = true;
    }

    return () => {
      stack.splice(stack.indexOf(item), 1);
      if (stack.length === 0) {
        document.removeEventListener("keydown", onKeyDown);
        listening = false;
      }
    };
  }, [active]);
}
