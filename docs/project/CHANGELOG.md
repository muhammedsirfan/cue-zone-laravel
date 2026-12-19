# Changelog

What shipped in this project, newest first.

## Unreleased

Ported from the TypeScript Cue Zone app, adapted to this project's fixed status flow and one device per ticket:

- Customer-visible notes (FR-TK-6): a note can be marked "Show to customer" and then appears on the QR status page. Notes stay internal by default.
- Customer answers the estimate from the status page (FR-TK-9): approve or decline, with an optional reason. The answer is recorded and staff are alerted; staff still move the ticket. A new diagnosis clears the answer.
- Call-back requests (FR-AI-7): the customer asks for a call back from the status page (one open request per ticket). Staff work through them at `/vendor/callbacks` or on the ticket, and mark each one done. The `source` column is ready for the AI voice agent.
