# The ticket workflow is fixed code, not data per vendor

Date: 2026-12-19\
Status: accepted

## Context

The TypeScript Cue Zone app stores its eight steps and their transitions as rows copied into each company (WF-02), but has no screen to change them (WL-11 was never built). The company SRS says the core workflow is the same for every vendor and only status names may change (FR-VN-7).

## Decision

The steps are the `TicketStatus` enum, the moves are `App\Support\Tickets\Workflow`, and their preconditions are `Guards`. Who may make a move comes from the vendor permission the transition names, not from fixed role names. Only `TicketWorkflow` and `TicketRecords` change a ticket's step, hold, resolution or closed state.

Stage records are append-only and the newest one counts. Work needed again on a second visit to a step is matched by the ticket's `stage_seq`. Money stays `decimal(12,2)`, with totals worked out on the server.

## Consequences

No workflow tables, check command or database trigger. Adding or reordering a step is a code change. Per-vendor renaming of statuses is not built yet.

## Alternatives considered

| Option | Why not |
| ------ | ------- |
| Workflow tables per vendor, as in the TypeScript app | Nothing can edit them, so they would only add joins and a way for one shop's data to be wrong. |
