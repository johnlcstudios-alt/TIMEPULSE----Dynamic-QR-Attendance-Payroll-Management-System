# TIMEPULSE Architecture

## Overview

TIMEPULSE is a **modular monolith** in plain PHP 8.3+ with a small custom framework (~20 core classes). No JS framework, no ORM magic — plain PDO, plain PHP templates. The design goals are auditability (every sensitive action leaves a trail), tenant safety (one choke point for context), and replaceability (clear module seams).

```
Browser ──► public/index.php (front controller)
              │  Session::start (hardened cookie, idle timeout)
              ├─ routes/{web,api,kiosk}.php ──► Router
              ├─ Middleware pipeline
              │    auth / guest / csrf / verified_org / role:* / permission:* / kiosk / throttle
              ├─ Controller (app/Modules/**/Controllers)
              │    └─ Services (app/Services/**)  ──►  Database (PDO)
              └─ View (resources/views, layouts.portal) ──► HTML/JSON/PDF/CSV
```

## Layer responsibilities

| Layer | Location | Responsibility |
|---|---|---|
| **Core** | `app/Core` | Env, Database (PDO singleton + tx helper), Router, Request/Response, View, Session, Auth, Rbac, TenantContext, Validator, Money (BCMath), Logger, Audit, RateLimiter, Portal/Url/Icons/Badges |
| **Middleware** | `app/Core/Middleware` | Authenticate, RedirectIfAuthenticated, VerifyCsrfToken, EnsureActiveOrganization, Role/Permission, KioskAuthenticate, ApiHeaders, ThrottleRequests |
| **Modules** | `app/Modules/*` | One folder per bounded area (Authentication, Platform, Organization, Employees, Schedules, Attendance, DynamicQR, Kiosks, Timesheets, Leaves, Payroll, Payslips, Reports, Notifications, Audit, EmployeePortal). Each has `Routes.php` + `Controllers/` |
| **Services** | `app/Services` | Domain logic: `Authentication`, `Attendance` (ScheduleResolver, AttendanceStateMachine, DailyAttendanceProcessor, AttendanceScanService, AttendanceStatsService), `DynamicQR` (QrCredentialService), `Timesheets`, `Payroll` (PayrollService, PayslipPdfGenerator), `NotificationService`, `Mailer` |
| **Views** | `resources/views` | Plain PHP templates; `layouts.portal` is the single authenticated shell; escaping via `e()` everywhere |
| **Routes** | `routes/` | Declarative route tables per channel (web / api / kiosk) |

## Request lifecycle

1. `public/index.php` boots composer autoload, defines `BASE_PATH`, instantiates `Application`.
2. `Application::run()` — starts the hardened session, loads route files, matches the request (404/405 handling), resolves params.
3. Middleware pipeline runs outermost-first (auth → csrf → permission …). Any middleware may short-circuit (401/403/419/429).
4. The controller action runs; domain work is delegated to services; transactions wrap multi-step mutations.
5. Exceptions funnel through one handler: `ValidationException` → 422 + flash errors, `AuthException` → login redirect, `ForbiddenException` → 403, `BusinessRuleException` → flash + back, others → 500 + log (never leaking internals).
6. `Response::send()` emits security headers + body (HTML / JSON / download).

## Key flows

### Dynamic QR attendance (the core loop)

```
Employee portal                      Kiosk (browser)                     Server
────────────────                     ───────────────                     ──────
POST /api/employee/qr-token  ──►  QrCredentialService::issue()
                                  · revoke prior active credentials
                                  · insert SHA-256(token), expires = now+TTL
        ◄── JSON { token, svg }   (SVG rendered server-side; QR encodes
                                   {version, type:"attendance", credential})

                          scan ──►  POST /kiosk/api/scan {credential, intent?}
                                    KioskAuthenticate (device session)
                                    RateLimiter (per kiosk)
                                    BEGIN TRANSACTION
                                    · SELECT ... FOR UPDATE on token hash
                                    · org match, expiry, employee active
                                    · UPDATE ... SET consumed WHERE status='active'
                                      AND expires_at > now   ← atomic single use
                                    · ScheduleResolver → work_date (overnight aware)
                                    · AttendanceStateMachine → validate intent /
                                      choose deterministic next event
                                    · INSERT attendance_event
                                    · DailyAttendanceProcessor::recompute()
                                    COMMIT
        ◄── notification       ◄── JSON {accepted, event_type, time, message}
```

**Overnight handling.** `ScheduleResolver::resolveWorkDate()` attaches events to the shift-start business date: early-morning events (before 05:00) belong to yesterday when yesterday's schedule is an overnight shift starting ≥ 18:00; non-TIME_IN events attach to the open shift's `work_date`.

**State machine.** `TIME_IN → BREAK_OUT → BREAK_IN → TIME_OUT` with explicit employee intent validated against `acceptableEvents()`; invalid intents are rejected server-side (a kiosk can never *force* an illegal transition). Completed days reject further scans; anomalies (missing time out, unpaired break, duplicate time-in, work-on-leave) are raised to `attendance_exceptions`.

### Timesheet processing

1. HR creates a `timesheet_period` (range).
2. **Generate** — `TimesheetService::generate()` freezes per-day `timesheet_day_details` from `daily_attendance`, aggregates present/absent/late/undertime/ND/holiday/rest buckets, counts exceptions. Regeneration creates a new immutable **version**.
3. **Submit → Approve** — entries become `approved` (version pinned); the period must be approved before payroll can consume it.
4. Overtime is **not** auto-payable: recorded extra minutes sit in pending; only applied `attendance_adjustments` of type `overtime` (with `approved_minutes`) transfer minutes into the payable `overtime_minutes` bucket.

### Payroll processing

```
createPeriod → process → submit → approve → lock → publish
                                  (separation of duties: preparer ≠ approver)
```

`PayrollService::process()` per employee:
1. Resolve **effective-dated** compensation profile (at period end) and the **approved, effective rule set**.
2. Derive daily/hourly equivalents (monthly ÷ divisor rule, default 313).
3. Basic earnings per salary type (monthly minus unpaid absences; daily × paid days; hourly × minutes).
4. Premiums from rule params: OT ×1.25, night differential ×0.10, regular-holiday extra ×1.0, special-holiday extra ×0.30, rest-day extra ×0.30.
5. Recurring components (allowances/bonuses/deductions).
6. Statutory contributions from JSON configs (SSS brackets, PhilHealth 5% floor/ceiling, Pag-IBIG 2% capped) on a monthly-equivalent base, prorated to the period; skipped when gross = 0.
7. Withholding tax from frequency-specific bracket tables; minimum-wage exemption honored.
8. Loan installments capped so **net pay never goes negative** (remainder deferred).
9. Persist `payroll_item` + earning/deduction lines + **immutable snapshot** (profile, rule-set version, inputs, rates).
10. Refresh batch totals; flag anomalies.

**Lock** applies loan installments (balance updates + `loan_installments` rows). **Publish** creates `payslips` (one per item, unique), notifies employees, and generates Dompdf PDFs **from the stored snapshot** — an old payslip never recalculates against newer rates.

## Security architecture

See [SECURITY.md](SECURITY.md) for the threat model. Highlights: every state-changing request is CSRF-checked; every route declares its auth/role/permission middleware; every tenant query goes through `TenantContext`; secrets are hashed (passwords, QR tokens, kiosk secrets, reset tokens, payslip verification codes); uploads and PDFs live outside the web root.

## Performance notes

- Indexes on all `(organization_id, date-ish)` query paths; dashboards aggregate with SQL `SUM/CASE`.
- Static assets are fingerprint-busted by query string; vendor JS is served locally (no CDN dependency at runtime).
- O(n) loops over employees/days are bounded by org size; migrations and seeders run chunked.

## Extending

- New module: create `app/Modules/<Name>/Routes.php` + controllers, register from `routes/web.php`, add permissions in `RbacSeeder` + role mappings.
- New report: add an entry to `ReportsController::REPORTS` and a `runReport()` branch.
- New statutory rule: seed a new `payroll_rule_sets` version (draft → review → approve); the engine only reads approved sets.
