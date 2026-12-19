# Changelog

What shipped in this project, newest first.

## Unreleased

- Ticket photos on private storage, up to 20 per ticket, shown only to people who can open the ticket (PH-01, PH-02, PH-05). Needs the new `ticket_photos` migration.

- Board of open tickets by step, ticket priority, overdue and on-hold flags, and list filters for them (SD-10, WF-12, TK-06).

- The TypeScript app's workflow replaces the old status list: Intake, Inspection, Estimate, Approval, Repair, Testing, Handover, plus Cancelled, with stage records, guards, hold, reopen and a tax percent per shop (WF-01, WF-03 to WF-09). The database needs `migrate:fresh --seed`. See `decisions/0001-the-ticket-workflow-is-fixed-code.md`.

Ported from the TypeScript Cue Zone app, adapted to one device per ticket:

- Customer-visible notes (FR-TK-6): a note can be marked "Show to customer" and then appears on the QR status page. Notes stay internal by default.
- Customer answers the estimate from the status page (FR-TK-9): approve or decline, with an optional reason. The answer is recorded and staff are alerted; staff still move the ticket. A new estimate needs a new answer.
- Call-back requests (FR-AI-7): the customer asks for a call back from the status page (one open request per ticket). Staff work through them at `/vendor/callbacks` or on the ticket, and mark each one done. The `source` column is ready for the AI voice agent.
