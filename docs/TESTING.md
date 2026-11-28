# TIMEPULSE Testing Guide

## Automated test suite

Run from the project root:

```bash
php vendor\phpunit\phpunit\phpunit        # Windows
php vendor/phpunit/phpunit/phpunit        # Linux/macOS
```

- Tests run against the dedicated **`timepulse_test`** database (auto-created; migrations + RBAC/payroll seeders applied by `tests/bootstrap.php`).
- Tenant tables are truncated around every test for full isolation.
- Current status: **42 tests, 146 assertions — all passing.**

### Suite layout

| Suite | File | Covers |
|---|---|---|
| Unit | `tests/Unit/MoneyTest.php` | Decimal-safe arithmetic, half-up rounding, guards against non-numeric input |
| Unit | `tests/Unit/AttendanceStateMachineTest.php` | All transitions, rejected transitions, deterministic cycle, open-break forcing |
| Security | `tests/Security/QrCredentialSecurityTest.php` | Hashed storage (raw token never persisted), prior-credential revocation, expiry, single-use consumption, tampered/unknown tokens, QR SVG contains no plaintext, TTL clamping |
| Feature | `tests/Feature/AttendanceFlowTest.php` | Full kiosk day cycle → daily summary, invalid-transition rejection, malformed credentials, overnight-shift `work_date` + night differential, holiday & approved-leave statuses |
| Feature | `tests/Feature/PayrollComputationTest.php` | Hourly basic/OT/ND exact amounts, monthly absent deduction (divisor 313), daily paid-days, zero-gross ⇒ no contributions, loan affordability cap, approved-OT-only, deterministic reprocessing, unapproved-rule-set guard |
| Integration | `tests/Integration/TenantIsolationTest.php` | Ownership assertions, foreign-kiosk scan rejection, revoked-kiosk rejection, deactivated-employee rejection, payroll scoping, foreign payslip lookup |

### Determinism

Same inputs + same rule-set version ⇒ identical gross/net. `testDeterministicRecalculation` reprocesses a period and asserts byte-identical results.

---

## Manual QA scenarios

Use the seeded demo environment (`php bin/seed.php`). Demo accounts are listed in the [README](../README.md#demo-accounts).

### 1. Authentication & RBAC

1. Log in with each demo account; verify the portal (platform / organization / employee) matches the role.
2. Wrong password ×5 → account locks (progressive minutes); platform admin can clear via *Platform Users → Unlock*.
3. Password reset: request link, use the queued email (check `email_outbox` when SMTP is off), reset, verify old sessions are revoked.
4. As HR, open *Payroll → Register* → expect **403**. As payroll officer, open an employee edit page → expect **403**.

### 2. Organization lifecycle

1. Register a new organization at `/register-organization` → status *pending*.
2. Platform admin → *Pending Registrations* → Approve; owner can now access `/organization`.
3. Suspend the org → member sessions die; reactivate restores access.

### 3. HR configuration

1. As owner/HR: create a department + position; register an employee (auto-suggested number); assign schedule; set compensation.
2. Invite a portal account from the employee page; log in as the employee (must change password banner appears).

### 4. Dynamic QR attendance (end-to-end)

1. Employee → *My Attendance QR*: QR renders, countdown runs, auto-refresh ~every 15 s; a new code invalidates the old one.
2. Kiosk login (`/kiosk/login`, device credentials from the README) → camera view opens.
3. Scan the QR → server-validated `TIME_IN` (green panel, masked name).
4. Repeat for Break Out / Break In / Time Out (Auto cycles; use the intent buttons to choose).
5. Negative checks: scan the same QR twice (replay → rejected), scan from the other org's kiosk (rejected), let a code expire before scanning (rejected), scan a photo of an old code (unrecognized/expired).
6. Verify the events on *My Attendance* and on the org *Attendance* view; check the daily row status becomes PRESENT/LATE and worked minutes compute.

### 5. Exceptions & corrections

1. Simulate a missing Time Out (Time In only) → an open `missing_time_out` exception appears on *Attendance → Exceptions*.
2. Employee submits a correction (*Attendance Corrections*) → HR approves with a proposed time → event inserted with source `correction`, original events preserved, daily summary recomputed.
3. Overtime: employee submits an *overtime authorization* request; approver enters approved minutes; the next timesheet generation moves minutes from pending to payable.

### 6. Timesheets & leave

1. Create a timesheet period → Generate → entries appear with frozen day details.
2. Submit → approve (as owner) → lock.
3. Leave: employee files a request (balance-validated); HR approves; daily attendance flips to ON_LEAVE for covered days; cancelling restores the balance.

### 7. Payroll end-to-end

1. *Payroll Periods* → create a period matching the approved timesheet range → **Process**.
2. Inspect items: earnings lines, deduction lines, employer share, anomaly flags.
3. Submit → Approve → **Lock** (loan installments applied) → **Publish** (payslips created + PDFs generated).
4. Employee → *My Payslips* → download PDF; verify figures match the stored snapshot (open the same payslip later — never recalculated).
5. Try reprocessing a locked period → refused.

### 8. Tenant isolation (manual)

1. As Org A owner, open `http://<app>/organization/employees/{orgB-employee-id}` → 404.
2. Same for org B payroll item id and payslip id → 404.
3. Org B kiosk scanning an Org A QR → "belongs to a different organization".

### 9. Reports

1. Open *Reports* → run Daily Attendance, Payroll Register, Employer Contributions.
2. Export CSV (opens in Excel, UTF-8 BOM) and PDF (landscape, filtered header).
3. Confirm filters (date range, department, employee, status, period) change the result set.

### 10. Responsiveness

Check dashboard, employee list, QR page and kiosk UI at 1440 px, 1024 px, 768 px and 390 px widths; the sidebar collapses to a hamburger below 860 px and tables scroll horizontally.

---

## Documented gaps / not testable here

- **SMTP delivery** requires a live relay; the queue + `bin/mail.php` flusher are implemented but actual deliverability must be verified against a real mailbox.
- **Camera scanning on real devices** (mobile Chrome/Safari camera permissions) needs physical device QA — the browser API paths follow html5-qrcode's documented behavior and kiosk.js handles `NotAllowedError`/`NotFoundError`.
- **Statutory rates** cannot be "tested" against law — see [PAYROLL_RULES.md](PAYROLL_RULES.md) verification checklist.
