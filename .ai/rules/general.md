---
paths:
  - "**/*.{php,ts,tsx}"
---

# General

## Comment why, not what

Comments earn their place by recording a reason the code cannot state itself: a constraint, a trap, a rejected alternative. Delete anything that restates the code, narrates the obvious, or repeats a type the signature already declares.

Do not add a docblock that only re-types a fully typed signature. Do not caption a section ("// Loop over users", "// Validate input"). Do not name the caller ("Dispatched from FooController@bar") — that is what a search is for.

Keep it to one or two lines. If an explanation needs a paragraph, the code usually needs the rework instead.
