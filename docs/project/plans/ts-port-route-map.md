# Porting the TypeScript Cue Zone app: route map and build order

The source is the Next.js app in `urbanhub/cue-zone`. The target is this Laravel template, with React + Inertia pages. Where the earlier Laravel build and the TypeScript app differ, the TypeScript shape wins:

- service types, not service templates;
- several items per ticket;
- a tracking link per ticket (`/t/{token}`) and a scan link (`/s/{token}`), not one QR per device;
- the company's own ticket prefix (`QZ-000001`).

Server code is PHP only. The `.tsx` files are the React pages, compiled by Vite into `public/build` at deploy time (`pnpm install && pnpm run build`; `public/build` is not committed).

Status: **Done** (built and tested in Laravel), **Convert** (exists in the old Laravel shape and is reworked to the TypeScript one), **New**.

## Data model

| TypeScript tables | Laravel | Status | Step |
| --- | --- | --- | --- |
| businesses, business_counters | vendors, vendor_sequences | Done | – |
| memberships, roles, member_roles, role_permissions, permissions | users.vendor_id, vendor_roles, vendor_staff, VendorPermission | Done | – |
| customers (language, recording consent) | vendor_customers | Convert | 1 |
| service_types, custom_field_definitions | service_templates, template_fields | Convert | 1 |
| tickets (prefix, tracking version, custom fields) | tickets | Convert | 1 |
| ticket_items | ticket_items (replaces service_devices) | New | 1 |
| workflow_stages, workflow_transitions | TicketStatus, Workflow (fixed code, decision 0001); per-company step names | Convert | 4 |
| inspections, estimates, estimate_lines, approvals, repair_entries, test_results, handovers | same names | Done | – |
| handover_item_checks | handover_item_checks | New | 2 |
| ticket_photos | ticket_photos | Done | – |
| callback_requests | callback_requests | Done | – |
| notes, ticket_history, audit_log, events, notification_log | ticket_events, the template's audit log | Convert | 2 |
| label_presets | label_presets | New | 2 |
| customer_invoices, customer_invoice_lines | customer_invoices, customer_invoice_lines | New | 2 |
| bookings | bookings | New | 3 |
| staff_alerts, staff_alert_seen | the template's notifications (bell) | Done | – |
| business_types, business_type_fields | industries (+ fields) | Convert | 5 |
| plans, plan_bands, subscriptions, subscription_events, invoices | plans, subscriptions, subscription_payments | Convert | 5 |
| wallet_ledger, voice_wallets, usage_daily | new | New | 7 |
| agent_api_keys, call_sessions, chat_sessions | new | New | 6–7 |
| app_issues, platform_audit_log | new / template audit | New | 5 |
| rate_limit_buckets | Laravel rate limiter | Done | – |

## Staff pages

| TypeScript route | Laravel route | Status | Step |
| --- | --- | --- | --- |
| /dashboard | /vendor/dashboard | Convert (per-role dashboards) | 4 |
| /tickets | /vendor/tickets | Convert (search by phone ending or item identifier) | 2 |
| /tickets/new | /vendor/tickets/create | Convert (several items, service type) | 1 |
| /tickets/[id] | /vendor/tickets/{ticket} | Convert (items) | 1–2 |
| /tickets/[id]/estimate | /vendor/tickets/{ticket}/estimate (print) | New | 2 |
| /tickets/[id]/receipt | /vendor/tickets/{ticket}/receipt (print) | Convert (from the job card) | 2 |
| /tickets/[id]/label | /vendor/tickets/{ticket}/label (print) | Convert (from the device sticker) | 2 |
| /tickets/[id]/handover-note | /vendor/tickets/{ticket}/handover-note (print) | New | 2 |
| /tickets/[id]/invoice/new, /invoice/[invoiceId] | /vendor/tickets/{ticket}/invoices… | New | 2 |
| board view (in /tickets) | /vendor/tickets/board | Done | – |
| /scan | /vendor/scan | New | 2 |
| /customers, /customers/[id] | /vendor/customers… | Convert (edit, language, consent) | 1 |
| /callbacks | /vendor/callbacks | Done | – |
| /bookings, /bookings/[id] | /vendor/bookings… | New | 3 |
| /reports | /vendor/reports | Convert | 4 |
| /welcome | /vendor/welcome | New | 4 |
| /admin (users) | /vendor/staff, /vendor/roles | Done | – |
| /admin/settings | /vendor/settings | Convert (prefix, time zone, tracking options, words) | 4 |
| /admin/service-types, /admin/fields | /vendor/service-types | Convert | 1 |
| /admin/steps | /vendor/settings/steps (rename only) | New | 4 |
| /admin/label-presets | /vendor/label-presets | New | 2 |
| /admin/billing | /vendor/subscription | Convert | 5 |
| /admin/audit | /vendor/audit | New | 4 |
| /admin/voice | /vendor/voice | New | 7 |
| /account/password | the template's settings | Done | – |

## Public pages

| TypeScript route | Laravel route | Status | Step |
| --- | --- | --- | --- |
| / | / (front page) | New | 3 |
| /login, /forgot-password | the template's auth | Done | – |
| /w/[slug] | /w/{slug} (branded sign-in) | New | 3 |
| /t/[token] | /t/{token} (tracking, replaces /q/{token}) | Convert | 3 |
| /t/[token]/chat, /t/[token]/call | /t/{token}/chat, /call | New | 7 |
| /s/[token] | /s/{token} (scan a label) | New | 2 |
| /b/[slug] | /b/{slug} (online booking) | New | 3 |

## Platform portal

| TypeScript route | Laravel route | Status | Step |
| --- | --- | --- | --- |
| /platform | /admin/dashboard | Convert (MRR, trials, due) | 5 |
| /platform/companies, /[id], /new | /admin/vendors… | Convert (set-password link, tabs) | 5 |
| /platform/business-types, /[id] | /admin/industries | Convert (fields, roles, label copied on create) | 5 |
| /platform/plans | /admin/plans | Convert (staff bands) | 5 |
| /platform/billing | /admin/billing | New | 5 |
| /platform/activity | /admin/activity | New | 5 |
| /platform/issues, /[id] | /admin/issues | New | 5 |
| /platform/system | /admin/system | New | 5 |
| /platform/voice | /admin/voice | New | 7 |

## APIs

| TypeScript route | Laravel route | Status | Step |
| --- | --- | --- | --- |
| /api/v1/me, dashboard, search, stages, service-types, technicians | /api/v1/… (Sanctum, staff token) | New | 6 |
| /api/v1/tickets, /[id], assign, hold, moves, transition, notes, timeline, records, photos | /api/v1/tickets/… | New | 6 |
| /api/v1/tickets/[id]/handover/check, /scan; /api/v1/scan/[token] | /api/v1/… | New | 6 |
| /api/v1/customers/lookup, /photos/upload, /photos/confirm | /api/v1/… | New | 6 |
| /api/v1/agent/* (config, lookup, calls, notes, callbacks) | /api/v1/agent/… (API key) | New | 6 |
| /api/health, /api/issues/client | /up, /api/issues | New | 6 |
| /api/cron/trial-reminders | scheduled command | New | 5 |

## Build order

1. **Done (2026-12-19).** **Data model to the TypeScript shape:** service types with their fields, several items per ticket, customer language and consent, the company's prefix, and a tracking token per ticket. Rework intake, the ticket page and customers on top of it.
2. **Staff ticket pages:** list search, printouts (receipt, estimate, label, handover note), label presets, invoices, scan.
3. **Public:** tracking page `/t`, scan `/s`, bookings `/b`, branded sign-in `/w`, front page.
4. **Staff extras:** dashboards per role, reports, welcome checklist, settings, step names, audit.
5. **Platform portal:** companies, business types, plans and bands, billing, activity, issues, system, trial reminders.
6. **APIs:** staff `/api/v1` and the agent API.
7. **Voice and chat**, behind the existing voice driver.

Each step ends with its tests passing, a commit and a push, and `docs/project/specs/ts-parity.md` updated.
