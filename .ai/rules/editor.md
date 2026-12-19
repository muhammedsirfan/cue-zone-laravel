---
paths:
  - "resources/js/components/vendor/editor/**"
---

# Editor

## Keep one copy of each ProseMirror package

Tiptap pulls every ProseMirror package through `@tiptap/pm`, but those packages also depend on each other with their own ranges. pnpm happily installs two copies of `prosemirror-model`; the cross-copy `instanceof` checks then fail and every split/wrap command silently stops working — Enter does nothing, lists and blockquotes do nothing. Tiptap's only signal is a console warning: "prosemirror-model is loaded more than once".

The versions are pinned by `overrides` in `pnpm-workspace.yaml` (pnpm 11+ no longer reads `pnpm.overrides` from package.json). After bumping any `@tiptap/*` package, re-check `ls node_modules/.pnpm | grep prosemirror` and update the overrides. No test guards it (Tiptap runs its duplicate-copy check once per module load, on the first editor built), so re-run that `ls` after every bump.
