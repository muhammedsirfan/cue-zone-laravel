# TypeScript Cue Zone → Laravel parity

Every requirement row in the TypeScript app's `docs/SRS.md`, with what the Laravel project has. Rows the TS app never built are not owed. This is the checklist the port is reported against; a row is **Ported** only when a test covers it.

Status values: **Ported** (tested here), **Different** (exists in Laravel in another shape, to be reworked), **Not ported**, **Not owed**.

| Id | Requirement (TS) | TS status | Laravel phase | Laravel status |
| --- | --- | --- | --- | --- |
| PL-01 | Let the platform owner create a company by choosing a business type and a plan and entering the first admin's name and email | Built | P8 Platform | Not ported |
| PL-02 | Show a temporary password once at creation | Superseded by PL-06 (M33). Other staf… | P8 Platform | Not owed (not built in TS) |
| PL-03 | List companies in a searchable, paged table with plan, status, staff count and activity; a company page with tabs (overview, billing, voi… | Built | P8 Platform | Not ported |
| PL-04 | Keep the platform owner's login free of any company membership, so it cannot read tickets or customers | Built | P8 Platform | Not ported |
| PL-05 | Let the platform owner suspend and reactivate a company, reset a password or delete a company | Partial: suspend and reactivate built… | P8 Platform | Not ported |
| PL-06 | Email the first admin a one-use "set your password" link (24 h) and show the same link to copy, with whether the email went out | Built (Q137) | P8 Platform | Not ported |
| PL-07 | Make a new sign-in link and email it again while the first admin has not yet set a password; refuse after that | Built | P8 Platform | Not ported |
| PL-08 | Show a platform dashboard: revenue (MRR) and company growth charts, trials ending, payments due, suspended companies, companies needing a… | Built | P8 Platform | Not ported |
| PL-09 | Pages for billing (invoices, due), voice and AI use across companies, platform activity log, and system status (database, email login che… | Built (Q147) | P8 Platform | Not ported |
| BT-01 | Offer business types from the database: electronics, laptops, mobile, vehicles, appliances, other; the platform owner can add, edit and s… | Built (M19) | P1 Schema | Not ported |
| BT-02 | Copy the type's words, a service type, a label design, intake fields and the default roles, permissions, steps and transitions into the n… | Built | P1 Schema | Not ported |
| BT-03 | Let each company then diverge by editing its own copy; later type changes do not alter existing companies unless the owner copies new fie… | Built | P1 Schema | Not ported |
| WL-01 | Show the company's name, logo and colour in the staff app, on labels and on the tracking page, from one source | Built | P1 Schema / P5 | Not ported |
| WL-02 | Accept only a company colour dark enough for white text (4.5:1); default is Cue green `#0a7d5a` (Q143) | Built | P1 Schema / P5 | Not ported |
| WL-03 | Let an admin set contact details (phone, email, address, website) shown to customers | Built | P1 Schema / P5 | Not ported |
| WL-04 | Let an admin choose what the tracking page shows and switch it off | Built | P1 Schema / P5 | Not ported |
| WL-05 | Let a company rename four words (item, technician, repair, ticket; singular and plural) across staff screens, emails and the tracking page | Built | P1 Schema / P5 | Not ported |
| WL-06 | Let an admin add, rename and switch off service types (never delete; the last active one stays) | Built | P1 Schema / P5 | Not ported |
| WL-07 | Let an admin define custom intake fields per service type (text, number, date, yes/no, choice), mark which show publicly, and switch them… | Built | P1 Schema / P5 | Not ported |
| WL-08 | Let an admin rename steps, the customer-facing step text and the move buttons; keys, order and rules never change | Built | P1 Schema / P5 | Not ported |
| WL-09 | Let an admin design labels (size, fields, QR colour and logo) with a live preview and choose a default per service type | Built | P1 Schema / P5 | Not ported |
| WL-10 | Let a company use its own web address, app icon and branded sign-in page | Partial: branded sign-in `/w/{slug}`,… | P1 Schema / P5 | Not ported |
| WL-11 | Let an admin add, remove and reorder steps and build a form per step | Planned | P1 Schema / P5 | Not owed (not built in TS) |
| WL-12 | Let staff edit custom field values and item details after intake | Partial: item details editable before… | P1 Schema / P5 | Not ported |
| WL-13 | Upload a company logo to public storage and use it as the favicon | Built (M14) | P1 Schema / P5 | Not ported |
| WL-14 | Light and dark mode for staff | Built (M14) | P1 Schema / P5 | Not ported |
| BL-01 | Offer the plans Basic, Standard and Premium with price bands by number of active staff, editable by the platform owner; bands may not ove… | Built (M34) | P8 Platform | Not ported |
| BL-02 | Give each company a subscription: trial, active, payment due, suspended; the owner can change plan, extend a trial, suspend and reactivat… | Built | P8 Platform | Not ported |
| BL-03 | Refuse a new active staff member above the plan's band, with a message that says what to do | Built | P8 Platform | Not ported |
| BL-04 | Lock features by plan: AI chat (Standard, Premium), AI voice (Premium), report export (Standard, Premium) | Built | P8 Platform | Not ported |
| BL-05 | Keep AI credits as a prepaid wallet with an append-only ledger, top-ups, charges, a low-balance warning and an automatic pause of the AI … | Built | P8 Platform | Not ported |
| BL-06 | Produce invoices and mark them paid; payments go through a simulated provider | Built (simulated) | P8 Platform | Not ported |
| BL-07 | Show the platform owner revenue, growth, trials, payments due and companies needing attention, with counts only | Built | P8 Platform | Not ported |
| BL-08 | Let the platform owner manage business types and the fields each type gives a new company | Built | P8 Platform | Not ported |
| BL-09 | Count included use per billing period (chats when the customer sends the first message; voice minutes as started minutes of ended calls),… | Built (Q138, Q139) | P8 Platform | Not ported |
| BL-10 | Show the company admin a billing page: plan cards with the current plan marked, what is included and used this month, credit balance, pac… | Built | P8 Platform | Not ported |
| BL-11 | Let a company change its own plan | Not built by decision (Q142): the pla… | P8 Platform | Not owed (not built in TS) |
| SEC-01 | Check every action against the user's permissions through one function, never by role name in screens or services | Built | All | Not ported |
| SEC-02 | Support two scopes: `all` and `assigned` (technicians see only tickets assigned to them) | Built | All | Not ported |
| SEC-03 | Keep each company's data separate; the database blocks cross-company reads and writes even if application code is wrong | Built | All | Not ported |
| SEC-04 | Give each company its own copy of roles and permissions | Built | All | Not ported |
| SEC-05 | Have no public sign-up. Admins create staff with a temporary password shown once, changed at first sign-in | Built | All | Not ported |
| SEC-06 | Stop an admin from deactivating or demoting themselves | Built | All | Not ported |
| SEC-07 | Not expose app tables through the database's public API; the browser reaches data only through the server | Built | All | Not ported |
| SEC-08 | Keep sign-in cookies httpOnly | Built | All | Not ported |
| SEC-09 | Rate-limit sign-in, tracking pages, the assistant, the API and the agent API | Built | All | Not ported |
| SEC-10 | Forgot password: an email link to set a new password; invite and reset links land on `/account/password` | Built (M18, M33) | All | Not ported |
| SEC-11 | Agent API keys are stored hashed, shown once, and never sent to a browser | Built | All | Not ported |
| CU-01 | Find a customer by phone (normalised to E.164 using the company's country) and show their earlier tickets | Built | P4 Intake | Not ported |
| CU-02 | Keep one customer per phone number per company | Built | P4 Intake | Not ported |
| CU-03 | Record name, phone, email, preferred language (English, Arabic, Hindi) and recording consent | Built | P4 Intake | Not ported |
| CU-04 | Let reception, manager and admin search, view and edit customers | Built | P4 Intake | Not ported |
| TK-01 | Create a ticket from the intake form: customer, service type, items, problem, priority, expected date | Built | P4 Intake | Not ported |
| TK-02 | Number tickets per company: prefix (default `QZ`), dash, six-digit sequence that never resets | Built | P4 Intake | Not ported |
| TK-03 | Allow the prefix to change only before the first ticket exists | Built | P4 Intake | Not ported |
| TK-04 | Require customer name, phone, service type and problem | Built | P4 Intake | Not ported |
| TK-05 | Record per item: type, brand, model, identifier (serial or plate), problem | Built | P4 Intake | Not ported |
| TK-06 | Support priority low, normal, high, urgent (display only) | Built | P4 Intake | Not ported |
| TK-07 | Hold the expected date in the company time zone; overdue = before today and not closed; show "Due" and an overdue badge on list, board an… | Built | P4 Intake | Not ported |
| TK-08 | Store custom intake fields defined for the service type | Built | P4 Intake | Not ported |
| TK-09 | Let admin and manager assign and unassign a technician | Built | P4 Intake | Not ported |
| TK-10 | Fix a ticket's service type after intake | Built | P4 Intake | Not ported |
| TK-11 | Keep a version number that rises on each change and protects against two people editing at once | Built | P4 Intake | Not ported |
| TK-12 | Hold several items on one ticket; add, edit and remove items before Repair (remove before Estimate) | Built (M15) | P4 Intake | Not ported |
| TK-13 | Capture the customer's signature at intake | Built (M15) | P4 Intake | Not ported |
| TK-14 | Open the new ticket with a "Print labels" prompt | Built (M29) | P4 Intake | Not ported |
| PH-01 | Attach photos to a ticket (kinds: intake, inspection, repair, handover, other) | Built | P4 Intake | Not ported |
| PH-02 | Accept JPEG, PNG, WebP up to 10 MB, compressed in the browser to 1600 px, at most 20 per ticket | Built | P4 Intake | Not ported |
| PH-03 | Upload straight to private storage with a signed upload token, then confirm size and type on the server | Built | P4 Intake | Not ported |
| PH-04 | Show photos only through short-lived signed links, for people with access to the ticket | Built | P4 Intake | Not ported |
| PH-05 | Remove a photo (hidden, file kept for the audit trail); needs `ticket.update`, so technicians cannot (Q74) | Built | P4 Intake | Not ported |
| WF-01 | Move tickets through Intake, Inspection, Estimate, Approval, Repair, Testing, Handover, plus Cancelled | Built | P3 Workflow | Not ported |
| WF-02 | Keep steps and transitions as data per company and service type | Built | P3 Workflow | Not ported |
| WF-03 | Apply the default transitions: forward moves, Approval to Handover when rejected, Testing back to Repair when failed, cancel from any ope… | Built | P3 Workflow | Not ported |
| WF-04 | Check guards on a move (technician assigned, inspection recorded, estimate exists, approval decision, repair recorded, latest test result… | Built | P3 Workflow | Not ported |
| WF-05 | Close a ticket only when the handover is recorded; set the resolution (repaired, returned unrepaired, cancelled) | Built | P3 Workflow | Not ported |
| WF-06 | Let only admin and manager reopen, with a reason | Built | P3 Workflow | Not ported |
| WF-07 | Support hold (waiting for parts, waiting for customer, other); a held ticket cannot move except to cancel | Built | P3 Workflow | Not ported |
| WF-08 | Make each move one atomic action that refuses stale moves, repeats safely with an idempotency key, and writes history, audit and an event | Built | P3 Workflow | Not ported |
| WF-09 | Show only the moves the person's role can take; blocked moves show greyed with what is missing | Built | P3 Workflow | Not ported |
| WF-10 | Let only the workflow module change step, hold, resolution or closed state (database trigger and architecture test) | Built | P3 Workflow | Not ported |
| WF-11 | Validate every company's workflow data with a check command | Built | P3 Workflow | Not ported |
| WF-12 | Board view: drag a ticket or pick "Move to"; offer only moves the workflow and role allow; a refused move says why | Built (M17, fix after M34) | P3 Workflow | Not ported |
| SR-01 | Record inspection findings | Built | P3 Workflow | Not ported |
| SR-02 | Record an estimate as lines (description, quantity, unit price), subtotal, VAT at the company rate, total; revisions create new rows | Built (M17) | P3 Workflow | Not ported |
| SR-03 | Record the approval decision on a specific estimate with who decided, when and through which channel (staff or tracking page) | Built | P3 Workflow | Not ported |
| SR-04 | Record repair entries | Built | P3 Workflow | Not ported |
| SR-05 | Record test results (passed or failed) with notes | Built | P3 Workflow | Not ported |
| SR-06 | Record handover: collected-by name, time, notes | Built | P3 Workflow | Not ported |
| SR-07 | Accept a record only on an open ticket at that record's step | Built | P3 Workflow | Not ported |
| SR-08 | Make an old approval stop counting when the estimate changes | Built | P3 Workflow | Not ported |
| SR-09 | Handover checklist: tick every item by hand or by scanning its sticker before the ticket can close | Built (M17) | P3 Workflow | Not ported |
| SR-10 | Print a receipt and a handover note (A4 or thermal); the receipt carries the tracking QR | Built | P3 Workflow | Not ported |
| NT-01 | Add notes, internal or shared | Built | P7 Tracking | Not ported |
| NT-02 | Hide internal notes from people without permission, from the tracking page, and from the AI assistant and agent | Built | P7 Tracking | Not ported |
| NT-03 | Let only the author correct a note, keeping the original | Built | P7 Tracking | Not ported |
| SD-01 | Search tickets by number, phone ending or item identifier | Built | P5 Lists | Not ported |
| SD-02 | Filter by step, technician, date range, on hold, overdue, awaiting parts, unassigned, open only; quick-list chips | Built | P5 Lists | Not ported |
| SD-03 | Page results by ticket number | Built | P5 Lists | Not ported |
| SD-04 | Dashboard counts linking to the matching list | Built | P5 Lists | Not ported |
| SD-05 | A list of what needs doing now | Built | P5 Lists | Not ported |
| SD-06 | Limit counts and lists to the person's scope | Built | P5 Lists | Not ported |
| SD-07 | Reports from history (received, finished, turnaround, revenue, open by step, workload, voice use) with CSV and PDF export | Built (`/reports`, Q120) | P5 Lists | Not ported |
| SD-08 | A dashboard per person, chosen by permissions: front desk, my jobs, shop floor, business health, with trends and days waiting | Built (M27) | P5 Lists | Not ported |
| SD-09 | Command bar (Ctrl/⌘ K): search tickets and customers and jump to pages, without putting a phone number in an address | Built (Q125) | P5 Lists | Not ported |
| SD-10 | Board view of open tickets by step | Built (M17) | P5 Lists | Not ported |
| QR-01 | Give every ticket a signed QR token; the sticker carries the staff address `/s/<token>`; the customer has a separate tracking link `/t/<t… | Built | P6 QR / P7 Tracking | Not ported |
| QR-02 | Let staff regenerate or switch off the sticker and, separately, the tracking link | Built | P6 QR / P7 Tracking | Not ported |
| QR-03 | A signed-in staff member with access who scans a sticker lands on the ticket; signed out, they sign in and come back | Built | P6 QR / P7 Tracking | Not ported |
| QR-04 | Show the customer only public data: number, item summary (no serial or plate), customer-facing step, hold with a generic reason, expected… | Built | P6 QR / P7 Tracking | Not ported |
| QR-05 | Print one label per item ("Item n of N") as an exact-size PDF; choose design, size, items and copies at print time | Built | P6 QR / P7 Tracking | Not ported |
| QR-06 | Same response for unknown, switched-off and malformed links; rate limited; noindex and no-referrer | Built | P6 QR / P7 Tracking | Not ported |
| QR-07 | Support label printers directly (ZPL, ESC/POS) | Planned | P6 QR / P7 Tracking | Not owed (not built in TS) |
| QR-08 | Scan a sticker with the camera or a USB scanner from any staff page and open the ticket | Built | P6 QR / P7 Tracking | Not ported |
| QR-09 | Tracking page: timeline, public notes, current estimate, approve or decline, ask for a callback, and links to the AI chat and web call wh… | Built | P6 QR / P7 Tracking | Not ported |
| AU-01 | Keep an append-only audit log of who changed what and when, without raw phone or email | Built | P3 Workflow | Not ported |
| AU-02 | Show a ticket timeline merging history, notes, records and photos | Built | P3 Workflow | Not ported |
| AU-03 | Record domain events in the same transaction as the change and deliver them after commit, one dispatch at a time per process | Built (Q148) | P3 Workflow | Not ported |
| AU-04 | An activity log screen with filters and plain words | Built (`/admin/audit`, Q127) | P3 Workflow | Not ported |
| AU-05 | A platform audit log of the owner's actions, and an audit row for every agent API request | Built | P3 Workflow | Not ported |
| AD-01 | Users: list, create, change role, deactivate; show the plan's staff limit | Built | P1 Schema | Not ported |
| AD-02 | Settings, branding, service types, fields, steps, words, label designs, tax rate, notification switches, voice and assistant | Built | P1 Schema | Not ported |
| ST-01 | Settings: name, time zone, currency, default country, ticket prefix, contact, photo limits, tracking page options | Built | P9 Staff extras | Not ported |
| AD-03 | Reactivate a deactivated user from a screen | Planned | P1 Schema | Not owed (not built in TS) |
| AD-04 | Welcome checklist for a new company, with a "Get set up" card until done or dismissed | Built (Q126) | P1 Schema | Not ported |
| NO-01 | Email the customer when a ticket is received, its step changes, the estimate is ready (with the total) and it is ready for pickup; each s… | Built through Brevo SMTP (M30, Q145, … | P4 Intake | Not ported |
| NO-02 | Send staff push notifications for new assignments and step changes | Planned | P4 Intake | Not owed (not built in TS) |
| NO-03 | Log every message sent, without raw contact details; never send the same event twice | Built | P4 Intake | Not ported |
| NO-04 | Send SMS and WhatsApp with consent per channel | Planned (stubs behind `NotificationCh… | P4 Intake | Not owed (not built in TS) |
| NO-05 | Use one email design: Cue Zone header and buttons, the company's name and logo, and call and chat buttons when the assistant is offered | Built (Q144) | P4 Intake | Not ported |
| NO-06 | Send the tracking link to the customer by email from the ticket page | Built | P4 Intake | Not ported |
| PWA-01 | Be installable on phone and desktop with its own icon | Built | P5 Lists | Not ported |
| PWA-02 | Open an offline page and cache static files only; never cache ticket or personal data | Built | P5 Lists | Not ported |
| PWA-03 | Adapt to phone, tablet and computer (sidebar that folds on computers, top and bottom bars with "More" on phones), touch targets 44 px or … | Built (M26) | P5 Lists | Not ported |
| PWA-04 | Work offline and sync later with an outbox and idempotency keys, flagging conflicts | Planned | P5 Lists | Not owed (not built in TS) |
| PWA-05 | Show online or offline state and what is waiting to sync | Planned | P5 Lists | Not owed (not built in TS) |
| PWA-06 | Right-to-left layout for Arabic | Planned | P5 Lists | Not owed (not built in TS) |
| PWA-07 | Prompt to update when a new version is ready | Planned | P5 Lists | Not owed (not built in TS) |
| UX-01 | Menus built from the person's permissions, grouped by kind of work | Built (M26) | P5 Lists | Not ported |
| UX-02 | A public front page for signed-out visitors: what the product does, how a job moves, features, plans on sale; no sign-up form; noindex | Built (Q141) | P5 Lists | Not ported |
| UX-03 | Split sign-in page with the Cue Zone logo; company-branded sign-in at `/w/{slug}` | Built (M35) | P5 Lists | Not ported |
| UX-04 | Confirm risky actions in one dialog; loading skeleton on the dashboard; empty states | Built (Q128, Q129) | P5 Lists | Not ported |
| AS-01 | Offer a text chat about the job in English, Arabic or Hindi, as the company allows | Built | P10 Voice | Not ported |
| AS-02 | Offer a live web voice call in the browser in English, Arabic or Hindi, with captions, mute and hang-up | Built | P10 Voice | Not ported |
| AS-03 | Let the customer choose the language before starting and change it | Built | P10 Voice | Not ported |
| AS-04 | Answer only from the job's public facts and tools; never guess a date, price or cause; never read internal notes or other jobs | Built | P10 Voice | Not ported |
| AS-05 | Book a callback from the conversation; it appears in the staff callback queue | Built | P10 Voice | Not ported |
| AS-06 | Tell the customer they are talking to an AI | Partial: shown on the chat and call p… | P10 Voice | Not ported |
| AS-07 | Not approve estimates, change the job or take payments; ignore instructions hidden in data | Built | P10 Voice | Not ported |
| AS-08 | Offer the chat only on Standard and Premium and the call only on Premium, when credits allow and `GEMINI_API_KEY` is set; otherwise hide … | Built | P10 Voice | Not ported |
| AS-09 | Limit a call to 10 minutes; charge by the server clock; close abandoned calls at the cap; keep the provider's usage for cost study | Built (Q136) | P10 Voice | Not ported |
| AS-10 | Rate-limit chat turns (30 per job per 10 minutes) and calls per link and per address | Built | P10 Voice | Not ported |
| AS-11 | Keep ticketing working when the AI service fails | Built | P10 Voice | Not ported |
| AS-12 | Store a transcript and summary of each conversation | Not built: chat keeps nothing (Q134),… | P10 Voice | Not owed (not built in TS) |
| AS-13 | Hand a live conversation to a person | Partial: the assistant books a callba… | P10 Voice | Not ported |
| VA-01 | Hold a live voice conversation about a ticket in Arabic, Hindi and English | Built for web calls (AS-02); phone pl… | P10 API | Not ported |
| VA-02 | Let the customer choose the language before the call and change it | Built for web calls (AS-03) | P10 API | Not ported |
| VA-03 | Say at the start that the caller is speaking with an AI | Partial (AS-06) | P10 API | Not ported |
| VA-04 | Verify identity before sharing details. Web: holding the tracking link is the proof. Phone: caller's number matches the customer **and** … | Built for web; phone: number match bu… | P10 API | Not ported |
| VA-05 | Answer only from stored data; never invent prices or dates; never use internal notes | Built (AS-04) | P10 API | Not ported |
| VA-06 | Repeat back ticket numbers, dates and amounts to confirm | Planned | P10 API | Not owed (not built in TS) |
| VA-07 | Let the customer ask for a person at any time; hand over complaints, price disputes and safety issues | Partial (AS-13) | P10 API | Not ported |
| VA-08 | Log a callback request with a summary when no one is available or the AI is unsure | Built | P10 API | Not ported |
| VA-09 | Save a summary, transcript, language, duration and outcome | Partial: language, duration, cost and… | P10 API | Not ported |
| VA-10 | Record a new complaint only as a draft ticket for staff to confirm | Planned | P10 API | Not owed (not built in TS) |
| VA-11 | Make call links open one ticket only; calls use a one-use token | Built | P10 API | Not ported |
| VA-12 | Ask for consent before recording and follow each country's data rules | Planned (no recording is made today) | P10 API | Not owed (not built in TS) |
| VA-13 | Start replies within about 1.5 seconds and stop speaking when interrupted | Not measured; barge-in not checked wi… | P10 API | Not owed (not built in TS) |
| VA-14 | Keep ticketing working if the AI service fails | Built | P10 API | Not ported |
| VA-15 | Allow the speech provider to be swapped | Built (`VoiceProvider` interface) | P10 API | Not ported |
| VA-16 | Track minutes and cost per call and per company; let admins set greeting, hours and languages | Built | P10 API | Not ported |
| VA-17 | Offer chat when a call cannot connect | Built (the call page links to chat) | P10 API | Not ported |
| PC-01 | Answer calls to a company's phone number with the AI agent, through the built agent API | Proposed | P10 Voice | Not owed (not built in TS) |
| PC-02 | Get a phone number per company (or a shared one) from the chosen provider | Proposed | P10 Voice | Not owed (not built in TS) |
| PC-03 | Meet UAE (and other GCC) rules on internet calling and recording; a local telecom partner or SIP trunk may be needed, since local UAE num… | Proposed: not checked | P10 Voice | Not owed (not built in TS) |
| PC-04 | Run on paid Gemini (billing on); consider Vertex AI if data must stay in a region | Proposed | P10 Voice | Not owed (not built in TS) |
| PC-05 | Receive provider call events (webhooks) | Proposed (Q115: not built) | P10 Voice | Not owed (not built in TS) |
| NFR-01 | HTTPS only, strict content security policy with a per-request nonce, standard security headers; microphone allowed only for the call | Built | All | Not ported |
| NFR-02 | Validate every input on client and server with the same schemas | Built | All | Not ported |
| NFR-03 | Never log, audit or emit a raw phone or email | Built | All | Not ported |
| NFR-04 | Rate limits on tracking pages, sign-in, the API, the agent API and the assistant | Built | All | Not ported |
| NFR-05 | Accessibility basics: semantic HTML, labelled inputs, visible focus, 44 px targets, AA contrast (automated axe checks) | Built | All | Not ported |
| NFR-06 | Lighthouse mobile performance 80 on the ticket list and tracking page | Not yet measured (Q50) | All | Not owed (not built in TS) |
| NFR-07 | All user-facing text in one strings file, ready for translation | Built | All | Not ported |
| NFR-08 | Business logic in service modules that the UI and the APIs both call | Built | All | Not ported |
| NFR-09 | Show times in the company time zone, store them in UTC | Built | All | Not ported |
| NFR-10 | A health check endpoint | Built | All | Not ported |
| NFR-11 | Automated unit, integration, acceptance, architecture and browser tests, run in CI | Built locally; CI workflow exists, it… | All | Not ported |
| NFR-12 | Deployable on any host | Built | All | Not ported |
| NFR-13 | No phone sideways scrolling on staff pages at 375 px and 768 px; dark mode without contrast loss | Built (checked M23, M35) | All | Not ported |
| AC-01 | One ticket passes all seven steps with full history, and illegal jumps are refused |  | P2 Permissions | Not owed (not built in TS) |
| AC-02 | A rejected estimate ends correctly, and a failed test returns to Repair |  | P2 Permissions | Not owed (not built in TS) |
| AC-03 | Each role can do only what section 5.2 allows; technicians see only assigned tickets |  | P2 Permissions | Not owed (not built in TS) |
| AC-04 | Company A cannot reach company B's data through the app, the APIs, storage or the database |  | P2 Permissions | Not owed (not built in TS) |
| AC-05 | A sticker opens the right ticket, a switched-off link stops working, and the tracking page and assistant never show internal notes |  | P2 Permissions | Not owed (not built in TS) |
| AC-06 | Changing the label size changes the printed size |  | P2 Permissions | Not owed (not built in TS) |
| AC-07 | Changing a transition in the database changes behaviour with no code change |  | P2 Permissions | Not owed (not built in TS) |
| AC-08 | The platform owner can create a company and its admin, and cannot see its tickets |  | P2 Permissions | Not owed (not built in TS) |
| AC-09 | A company's name, logo, colour and words appear on the staff app, labels and tracking page |  | P2 Permissions | Not owed (not built in TS) |
| AC-10 | Two items go from intake to handover with labels, customer approval on the tracking page and scanned handover (golden path) |  | P2 Permissions | Not owed (not built in TS) |
| AC-11 | Plan limits hold: staff above the band refused, locked features refused, AI pauses at zero credits while tickets keep working |  | P2 Permissions | Not owed (not built in TS) |
| AC-12 | The assistant answers from the job's facts in English, Arabic and Hindi and books a callback |  | P2 Permissions | Not owed (not built in TS) |
| R-01 | A database query outside the access wrapper bypasses row-level security |  | P9 Staff extras | Not owed (not built in TS) |
| R-02 | Free hosting tiers may not allow commercial use |  | P9 Staff extras | Not owed (not built in TS) |
| R-03 | Free database limits and pausing |  | P9 Staff extras | Not owed (not built in TS) |
| R-04 | Library upgrades break the build |  | P9 Staff extras | Not owed (not built in TS) |
| R-05 | Small QR labels hard to scan |  | P9 Staff extras | Not owed (not built in TS) |
| R-06 | QR secret leaks or is rotated |  | P9 Staff extras | Not owed (not built in TS) |
| R-07 | Personal data leaks into logs |  | P9 Staff extras | Not owed (not built in TS) |
| R-08 | Workflow data edited into an invalid graph |  | P9 Staff extras | Not owed (not built in TS) |
| R-09 | Gulf Arabic and mixed Hindi-English recognised poorly |  | P9 Staff extras | Not owed (not built in TS) |
| R-10 | Internet-calling and recording rules, especially UAE |  | P9 Staff extras | Not owed (not built in TS) |
| R-11 | Phone number approvals take time |  | P9 Staff extras | Not owed (not built in TS) |
| R-12 | Offline sync conflicts |  | P9 Staff extras | Not owed (not built in TS) |
| R-13 | Gemini free tier: Google may use the conversations; rate limits |  | P9 Staff extras | Not owed (not built in TS) |
| R-14 | Customer emails filed as spam from a Gmail sender |  | P9 Staff extras | Not owed (not built in TS) |
| R-15 | AI cost above what the plan charges |  | P9 Staff extras | Not owed (not built in TS) |
| R-16 | Prompt injection through shop data or the customer |  | P9 Staff extras | Not owed (not built in TS) |
| OQ-01 | Which GCC country launches first? |  | — | Not owed (not built in TS) |
| OQ-04 | How long are call records kept, and should transcripts be stored at all (AS-12)? |  | — | Not owed (not built in TS) |
| OQ-05 | What is the running-cost target per call or per month, and are the placeholder plan prices final? |  | — | Not owed (not built in TS) |
| OQ-06 | What counts as a call "handled correctly", and is 8 in 10 measured in total or per language? |  | — | Not owed (not built in TS) |
| OQ-07 | When exactly is the AI "unsure" enough to hand over? |  | — | Not owed (not built in TS) |
| OQ-08 | Which actions must work offline first, and how does an offline ticket get its quoted number? |  | — | Not owed (not built in TS) |
| OQ-10 | Before going live: phone numbers in search addresses and hosting logs (Q43), the forwarded-address header (Q44), the BYPASSRLS check on t… |  | — | Not owed (not built in TS) |
| OQ-11 | Which phone route (build ourselves, LiveKit Agents, or Vapi/Retell), and how do we get UAE numbers (foreign provider, local telecom partn… |  | — | Not owed (not built in TS) |
| OQ-12 | Should the assistant say it is an AI out loud at the start of a call (AS-06)? Proposed: yes |  | — | Not owed (not built in TS) |
| OQ-13 | Should a customer be able to approve while the ticket is on hold "waiting for customer" (Q130)? Today staff release the hold first |  | — | Not owed (not built in TS) |
