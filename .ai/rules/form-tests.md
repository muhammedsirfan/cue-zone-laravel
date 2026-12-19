---
paths:
  - "resources/js/components/x/form/__tests__/**"
---

# Form Tests

## A component passed as children does not re-render when the provider's state changes

React preserves element identity for anything passed as `children`, so a component sitting inside `<TestForm>{...}</TestForm>` does NOT re-render when TestForm's state changes. Only components that consume the context themselves (via `useXField`/`useXForm`) re-render.

Any test of the form "does X re-render / refetch / re-emit when another field changes?" is vacuous if X is a plain child. Either make the probe consume the context, or drive the change from a component that does.

Same class of trap: assertions that count renders of something only mounted while a popover is open prove nothing with the popover closed. Verify a new regression test actually fails against the unfixed code before trusting it.
