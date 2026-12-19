# Changelog

What shipped in this project, newest first.

## Unreleased

- Tickets now have the TypeScript app's shape. The database needs `migrate:fresh --seed`.
  - Service types replace service templates. Each type names its item identifier (Serial number, IMEI, Plate number) and has its own ticket fields, which can be shown to the customer. A type is switched off, never deleted, and the last active one stays on (WL-06, WL-07).
  - A ticket holds up to 10 items: type, brand, model, identifier, accessories, condition and problem. Items can be edited until the repair starts and removed until the estimate, and one must remain (TK-05, TK-12, WL-12). Devices and their pages are gone.
  - Ticket numbers use the shop's prefix, default `QZ-000001`. The prefix can change only before the first ticket (TK-02, TK-03).
  - Customers record preferred language (English, Arabic, Hindi) and call-recording consent, and can be edited. A new customer needs an email, because the tracking link goes there (CU-01 to CU-04).
  - Each ticket has two signed links. The customer's tracking link `/t/{token}` opens that ticket with no phone check. The label's scan link `/s/{token}` opens the ticket for the shop's staff only. Raising the ticket's version revokes a link. Both pages send `no-referrer` and `noindex` (QR-01, QR-03, QR-04, QR-06).
  - The receipt (tracking QR) replaces the job card; the label (scan QR) replaces the device sticker.
  - Intake takes an internal note, and the promised date cannot be in the past.

- Ticket photos on private storage, up to 20 per ticket, shown only to people who can open the ticket (PH-01, PH-02, PH-05). Needs the new `ticket_photos` migration.

- Board of open tickets by step, ticket priority, overdue and on-hold flags, and list filters for them (SD-10, WF-12, TK-06).

- The TypeScript app's workflow replaces the old status list: Intake, Inspection, Estimate, Approval, Repair, Testing, Handover, plus Cancelled, with stage records, guards, hold, reopen and a tax percent per shop (WF-01, WF-03 to WF-09). The database needs `migrate:fresh --seed`. See `decisions/0001-the-ticket-workflow-is-fixed-code.md`.

Ported from the TypeScript Cue Zone app, adapted to one device per ticket (devices were replaced by items later):

- Customer-visible notes (FR-TK-6): a note can be marked "Show to customer" and then appears on the QR status page. Notes stay internal by default.
- Customer answers the estimate from the status page (FR-TK-9): approve or decline, with an optional reason. The answer is recorded and staff are alerted; staff still move the ticket. A new estimate needs a new answer.
- Call-back requests (FR-AI-7): the customer asks for a call back from the status page (one open request per ticket). Staff work through them at `/vendor/callbacks` or on the ticket, and mark each one done. The `source` column is ready for the AI voice agent.
