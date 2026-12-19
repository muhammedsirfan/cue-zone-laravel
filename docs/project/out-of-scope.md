# Out of scope

What this project is deliberately not doing, and why. A decision recorded here is one nobody has to relitigate — and one the client cannot be surprised by.

Move an item out of this file only through a dated entry in the relevant `requirements/*.md`.

## Not building

| What | Why not | Revisit when |
| ---- | ------- | ------------ |

## Explicitly deferred

| What | Why now is not the time | Depends on |
| ---- | ----------------------- | ---------- |
| Live AI voice (Gemini web call, `/b/{slug}` booking call) | The SRS requires a managed voice-agent platform, chosen after testing (FR-AI-10). The TS app's Gemini Live code does not carry over to PHP | Platform choice; `VoiceAgentDriver` is the seam |
| Vendor-configurable workflow steps and per-business vocabulary | This project uses the fixed `TicketStatus` flow; status renaming (FR-VN-7) can be added on top of it | A decision to rework the status model |
| Several items per ticket | This project's model is one device per ticket, with devices reused across visits | A decision to change the ticket model |
| Label designer, exact-size PDF labels, scan page | The device sticker print exists; label sizes (FR-VN-8) need their own design | Label size settings |
| Ticket photos (FR-TK-5) | Need the private-upload flow from `.ai/rules/uploads.md` | — |
| Platform issue log, usage tracking, trial reminders | Operational features of the TS deployment, not SRS requirements | — |
