# Laravel module build, 20 December 2026

All rows below describe source code in the Laravel workspace. The integration and test pass is deferred. The evidence-based checklist in ts-parity.md stays unchanged until there are results.

## Module map

| Area | Entry points | Work in this build |
| --- | --- | --- |
| Service desk | /vendor/tickets, /vendor/scan | Signatures, booking intake, label prompt, replacement and disabling of individual QR links, author corrections, resend tracking email |
| Print and invoicing | Ticket page, Print and share | A4 and 80 mm receipt layouts, estimate, handover note, per-item labels, saved stock and design defaults, customer invoice snapshots, cancellation and replacement |
| Public pages | /, /w/{slug}, /b/{slug}, /t/{token}, /s/{token} | Public plans, branded staff login, booking with optional location and AI-assisted draft, tracking preferences, customer messages and assistant |
| Shop management | /vendor/dashboard, /vendor/welcome, /vendor/bookings, /vendor/audit | Role-based work queues, shop checklist, optional public features, booking conversion, customer-facing step names, notification settings, activity list |
| Reports | /vendor/reports | Existing Excel export plus CSV series and printable summary, including voice time |
| Platform | /admin/billing, /admin/price-bands, /admin/business-defaults, /admin/activity, /admin/issues, /admin/system, /admin/voice | Plan pricing, starter fields and roles, subscription changes, trial extension, voice credits, admin setup links, operations pages |
| Shop billing | /vendor/subscription, /vendor/voice | Current plan, alternatives, period usage, agent keys, call history and recent agent requests |
| Staff and agent APIs | routes/panels/staff-api.php | Staff Sanctum endpoints and separate shop-scoped bearer keys for the agent. Phone lookups compare the ticket number and caller phone. |
| Background work | routes/console.php and app/Jobs/NotifyCustomerOfTicket.php | Existing subscription schedule with trial-specific wording, expired call settlement, per-channel delivery records. The read-only tickets:check-workflows command is available for the final pass. |

## Decisions and outstanding differences

- The company template still uses React and Inertia for existing screens. New standalone screens use Blade. The application server runs PHP.
- Tracking and message links use the ticket's existing signed token. Rotating it also starts a new message thread. Public messages can be read by anyone holding the current link.
- Staff use an explicit send action for onboarding links. The link expires after a day and the platform can replace it until it is accepted.
- Public voice booking fills a draft. The caller reviews the information and submits it. The build does not save an unconfirmed draft as a booking.
- Assistant setup reads GEMINI_API_KEY, GEMINI_CHAT_MODEL and GEMINI_LIVE_MODEL from Laravel configuration. No keys were copied. Calls use the configured provider and require available minutes. A live phone carrier, number ownership checks and human call transfers still need integration. The current handoff uses callbacks.
- Plans support included chats and minutes. Additional usage consumes prepaid credits at configured rates. Calls reserve up to ten minutes. Provider time remains separate. Postpaid overage invoicing and simulated self-service credit purchases remain open.
- Customer invoices currently use two decimal places. Exact currency-specific rounding, a full visual label editor, complete vocabulary overrides and full API payload parity remain open. PDF output uses the browser print dialog.
- Application permissions and vendor scopes enforce access. MySQL does not provide the source database's row-level security policies. Cross-shop access, invitation expiry, revocation and retries need explicit coverage.

## Final integration pass

Use an isolated MySQL test database with the template's required test naming convention. Preserve development data. The migration files in this workspace have not been applied in this build pass. The earlier SQLite attempt could not create tables with the template's MySQL-specific collation.

Regenerate routes and client bindings, compile PHP views and frontend assets, then run static checks, automated suites and browser flows. Include permission checks with two shops, booking conversion races, staff pricing boundaries, invoice numbering and cancellation, queue retries, QR revocation, print dimensions and assistant failure paths. Keep external mail, payment and voice providers isolated for verification. Record results before updating the parity checklist.
