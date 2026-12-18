# Beauty & Wellness — B0 design

Owner plan (approved 19 Dec 2026): `E:\ABOS\মালিকের-ফাইল\বিউটি-ওয়েলনেস-চূড়ান্ত-পরিকল্পনা.html` (v3.0).
This file is the developer pack for B0: tables, permission keys, booking-engine rules, routes/API, and the 4-way work split.
Module code `beauty`, folder `app/Modules/Beauty`, tables `bw_*`, FK names `bw<short>_…` (globally unique).

## 0. Fixed rules (from the owner-approved plan)

- One customer profile per **company** (existing `Customer` model, company-scoped; branch is a tag + a column on every document). The per-branch customer rule of Sales/depot is untouched — Beauty never writes `Customer` rows through the per-branch path; it uses `Customer` with `home_branch_id`.
- Prepaid (membership/package/gift card) = one company liability; revenue to the serving branch (setting `beauty.revenue_branch` = `served` | `sold`).
- Intercompany settlement only between legal entities (franchisor ↔ franchisee ↔ group companies).
- Franchisee / master = its own `Company`. Franchisor gives suggested/max price only (`beauty.franchise.fixed_price` default off + legal warning).
- Beauty keeps no ledger: bill = Sales/POS, stock = Inventory, pay/attendance = HR, approvals = Approval, notices = Notification/SMS outbox, audit = Audit engine.
- Every table: `public_id` + `HasPublicId` + `IsAudited` (or listed exempt), `company_id`, `branch_id` where it belongs to a branch, list totals on every list, no `->after()`.

## 1. Tables (ERD)

### 1.1 Catalog and people (B1)
| table | key columns | notes |
|---|---|---|
| `bw_brands` | company_id, name_en, name_bn, logo_attachment_id, accent, booking_slug (unique per platform), active | brand = look + catalog + prices |
| `bw_branch_profiles` | branch_id (unique), brand_id, timezone, currency, opens json (7 days × ranges), booking_lead_min, booking_horizon_days, cancel_window_min | one row per branch running Beauty |
| `bw_branch_closures` | branch_id, date, reason | holidays |
| `bw_service_categories` | company_id, name_en, name_bn, sort | |
| `bw_services` | company_id, category_id, code, name_en, name_bn, description, duration_min, prep_min, cleanup_min, processing json (segments: work/wait/work), price, vat_rate_id, product_id (Inventory item that Sales bills), online_bookable, clinical (bool), consent_form_id, active | price can be overridden per brand/branch |
| `bw_service_prices` | service_id, brand_id null, branch_id null, price, valid_from | most specific wins |
| `bw_service_variants` | service_id, name, extra_min, extra_price | e.g. long hair |
| `bw_service_recipes` | service_id, product_id, qty, unit | consumables cut by Inventory on completion |
| `bw_resource_types` | company_id, name, kind (chair/room/station/equipment) | |
| `bw_resources` | branch_id, type_id, name, capacity, active, out_of_service_until | |
| `bw_service_needs` | service_id, resource_type_id, qty | rooms/equipment a service needs |
| `bw_professionals` | company_id, employee_id (HR), display_name, bio, photo_attachment_id, home_branch_id, online_visible | |
| `bw_skills` | company_id, name | |
| `bw_professional_skills` | professional_id, skill_id, level, certified_until | |
| `bw_service_skills` | service_id, skill_id, min_level | who may do it |
| `bw_professional_branches` | professional_id, branch_id, from, to | temporary transfer |

### 1.2 Rota and booking (B2)
| table | key columns | notes |
|---|---|---|
| `bw_shifts` | professional_id, branch_id, date, start, end, breaks json | leave comes from HR |
| `bw_appointments` | company_id, branch_id, customer_id, channel (desk/phone/web/app/walkin/google), state, starts_at (UTC), ends_at, group_id null, deposit_due, deposit_paid, notes, created_by | states below |
| `bw_appointment_lines` | appointment_id, service_id, variant_id, professional_id, starts_at, ends_at, price, any_pro (bool) | one per service |
| `bw_slot_holds` | branch_id, holder (pro/resource), holder_id, starts_at, ends_at, appointment_line_id, **unique(holder, holder_id, slot_minute)** | the double-booking wall: one row per 5-minute cell |
| `bw_appointment_states` | appointment_id, from, to, by, at, reason | every transition |
| `bw_waitlist` | branch_id, customer_id, service_id, wanted_from, wanted_to, notified_at | |
| `bw_queue_tickets` | branch_id, day, number, customer_id null, name, services json, priority (normal/vip/elder), state (waiting/called/serving/done/left), eta_min | walk-in |
| `bw_tips` | appointment_id, professional_id, amount, sales_invoice_id | not revenue; pays out via HR |

Appointment states: `requested → confirmed → arrived → in_service → completed`; side exits `cancelled`, `no_show`, `rescheduled`, `partly_done`. Only `AppointmentFlow` changes state.

### 1.3 Commercial (B3)
| table | key columns |
|---|---|
| `bw_membership_plans` | company_id, brand_id null, name, period (month/quarter/year), price, benefits json, priority_booking, freeze_max_days |
| `bw_memberships` | plan_id, customer_id, sold_branch_id, starts_on, ends_on, state, auto_renew, sales_invoice_id |
| `bw_package_plans` | company_id, name, price, validity_days, lines json (service_id × sessions), branches json null, transferable |
| `bw_packages` | plan_id, customer_id, sold_branch_id, expires_on, sales_invoice_id, state |
| `bw_package_uses` | package_id, service_id, appointment_line_id, branch_id, at, reversed_by null — **insert-only** |
| `bw_commission_plans` | company_id, name, rules json (fixed/percent/tier/target/split, base = net of discount, refund, VAT) |
| `bw_commission_lines` | professional_id, source (service/product/tip), source_id, base, amount, period, state (open/approved/paid), payroll_ref |
| `bw_consent_forms` | company_id, name, version, questions json |
| `bw_consents` | form_id, version, customer_id, appointment_id, answers json, signed_at, signature_attachment_id, photo_consent |
| `bw_home_visits` | appointment_id, address, travel_min, travel_fee |

Liability: membership/package sale posts through Sales to a liability head (Accounts setting `beauty.prepaid_liability_head`); each use releases its share to revenue of the serving branch. Expiry → breakage per setting `beauty.breakage` (`on_expiry` | `never`).

### 1.4 Franchise and academy (B5)
| table | key columns |
|---|---|
| `bw_franchise_agreements` | franchisor_company_id, franchisee_company_id, type (unit/multi/area/master/conversion/management), parent_agreement_id (master), territory json, exclusive, opening_schedule json, initial_fee, royalty json (percent/fixed/tier/minimum), marketing_percent, price_mode (suggested/max), data_sharing (none/brand_profile), starts_on, ends_on, state |
| `bw_franchise_disclosures` | agreement_id, document_attachment_id, version, given_on, acknowledged_on, cooling_days |
| `bw_royalty_runs` | agreement_id, period, net_sales, royalty, marketing, vat, wht, sales_invoice_id (intercompany), state |
| `bw_cross_redemptions` | from_company_id, to_company_id, kind (package/gift/membership), source_id, value, period, settled_run_id |
| `bw_inspections` | branch_id, checklist_id, score, by, at |
| `bw_courses`, `bw_batches`, `bw_students`, `bw_enrolments` | academy |

## 2. Permission keys (go in `module.php` `permissions`, names in bn+en)

`beauty.view` · `beauty.dashboard` ·
`beauty.service.view|manage` · `beauty.price.manage` · `beauty.resource.manage` · `beauty.professional.view|manage` · `beauty.rota.view|manage` ·
`beauty.appointment.view|create|update|cancel|override` (override = book over a hold, audited, signature) ·
`beauty.queue.manage` · `beauty.checkout` · `beauty.tip.view` ·
`beauty.membership.view|sell|freeze|cancel` · `beauty.package.view|sell|transfer|refund` ·
`beauty.commission.view_own|view|approve` · `beauty.consent.view_sensitive` (every view audited) ·
`beauty.franchise.view|manage|royalty` · `beauty.inspection.manage` · `beauty.academy.manage` · `beauty.report.view` · `beauty.settings`.

Role templates: receptionist, stylist/therapist (own day + view_own commission), branch manager, brand admin, franchise admin, auditor (view only), owner/super admin (all).

## 3. Booking engine (Core: `App\Core\Booking`)

- `Availability::slots(branch, services[], pro|any, day)` → free start times. Inputs: branch hours − closures; pro shifts − breaks − HR leave; pro skills ≥ service skills; resources per `bw_service_needs`; existing holds; prep/cleanup; processing segments (wait segments free the pro, keep the chair).
- `Booker::book(request, idempotencyKey)` — one transaction: lock the branch row, re-check, insert `bw_slot_holds` cells (unique index = the wall), insert appointment + lines. Same key twice → same appointment.
- 5-minute cells; times stored UTC, shown in branch timezone.
- Every channel (desk, walk-in conversion, web, app, Google) calls the same two methods.
- Tests: two processes race for the last cell (like `TwoCountersRaceTest`), skill wall, resource wall, processing-time overlap, DST-free timezone shift, idempotency.

## 4. Routes / API

Web (auth, `beauty.*` keys): `beauty.calendar`, `beauty.appointment.*`, `beauty.queue.*`, `beauty.service.*`, `beauty.professional.*`, `beauty.resource.*`, `beauty.rota.*`, `beauty.membership.*`, `beauty.package.*`, `beauty.commission.*`, `beauty.franchise.*`, `beauty.report.*`.
Public (named throttles `beauty.public.*`): `/book/{brand}` pages + widget, customer portal (phone OTP), queue display `/queue/{branch}/{token}`.
API v1 (`/api/v1/beauty/…`, token scopes): branches, services, professionals, slots, appointments (create/reschedule/cancel, `Idempotency-Key` header), memberships, packages, loyalty balance. Webhooks: appointment.*, payment.*.

## 5. Work split (4 sessions)

| who | part |
|---|---|
| **Abos CO (me)** | B0 docs + screen samples; module skeleton (module.php, presets, menu, settings); **Core booking engine** (Availability, Booker, holds, race tests); calendar screen |
| **abos-64** | Front of house: walk-in queue + TV display, reception calendar interactions, checkout into POS (service + product + tip + package/membership redemption), consent forms on phone, staff phone view |
| **Abos CRM** | Customer side: single company profile + home branch, preferences/sensitive notes with access log, memberships, packages (liability + uses + breakage), loyalty/gift link, reminders/marketing, feedback |
| **Digital Commarce** | Digital: brand booking pages + widget, customer portal, online deposit/payment, Google booking, API v1 + webhooks, PWA |
| **Service Mgt** (when free) | Commission engine + tips → HR payroll, rota, resources/maintenance, franchise (agreements, royalty runs, cross-redemption settlement, inspections), academy |

Order: skeleton + engine first (everyone builds on them), then parts in parallel. Each part: sample → owner OK → code → demo (mgo) → Mac green → live.

## 6. Engines — everything runs through Core engines (owner, 19 Dec: "ইঞ্জিন দিয়ে চালাও সব কিছু, সেন্ট্রালি সব কিছু ম্যানেজ করো")

Rule: each job has ONE dedicated engine in `app/Core/Engines/<Name>/`. The engine holds the logic and never names a module. It reads/writes through a contract in `app/Core/Engines/<Name>/Contracts/`, which the Beauty module implements in `app/Modules/Beauty/<Area>/` and binds in `module.php` `bindings`. Screens, controllers and API call only the engine.

| engine | folder | owner | public doors |
|---|---|---|---|
| Booking | `Core/Engines/Booking` | CO ✅ | `BookingEngine::freeStarts()`, `::book()` (SlotTaken), `::place()`; `BookingFlow::move()` (the only state changer) |
| Schedule | `Core/Engines/Schedule` | CO ✅ (HR leave → Service Mgt) | `ScheduleEngine::workable()`, `::covers()`, `::branchOpen()` |
| Pricing | `Core/Engines/Pricing` | CO ✅ (off-peak, service charge → here, B3) | `PricingEngine::servicePrice()` |
| Queue | `Core/Engines/Queue` | abos-64 | issue token, call next (VIP → elder → normal), turn rotation, ETA (asks Schedule), left-with-reason |
| Consent | `Core/Engines/Consent` | abos-64 | form versions, answer + signature, required-before-start check, sensitive-view log |
| Prepaid | `Core/Engines/Prepaid` | CRM | package/membership/wallet/gift balances, insert-only use ledger, liability → revenue release, expiry breakage, family accounts |
| Commission | `Core/Engines/Commission` | Service Mgt | rules fixed/percent/tier/target/split (net of discount, refund, VAT), tip pool, rebooking bonus, chair-rental/freelance payouts → HR |
| Settlement | `Core/Engines/Settlement` | Service Mgt | royalty runs, intercompany invoices, cross-redemption settlement |

Existing Core engines used as they are: Posting/Sales/POS (bills), Inventory (stock cut by recipe), Approval (signatures), Notifications/SMS outbox, Audit, Print, NumberSeries, Attachment, Duplication, Report.
