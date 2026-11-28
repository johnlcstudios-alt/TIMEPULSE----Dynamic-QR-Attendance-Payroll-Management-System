# TIMEPULSE Database Design

Database: **MySQL 8 / MariaDB 10.4+**, InnoDB, `utf8mb4_unicode_ci`.
Name: `timepulse_db` (tests use `timepulse_test`). Migrations live in `database/migrations/*.sql` and run through `php bin/migrate.php` (idempotent, tracked in the `migrations` table). `php bin/db.php export` dumps a convenience SQL export.

Conventions: `id BIGINT UNSIGNED AUTO_INCREMENT` PKs; `organization_id` on every tenant-owned table; `created_at`/`updated_at` in **UTC**; event timestamps stored in **UTC** (`*_utc`) with org-local copies (`*_local`) for display; monetary columns `DECIMAL(12,2)`/`DECIMAL(12,4)`; durations in integer minutes; JSON columns only for *structured, validated* payloads (rule params, snapshots).

---

## Table groups

### Platform & organizations
| Table | Purpose |
|---|---|
| `organizations` | Tenant root. `slug` unique; `status`: pending → active / suspended / rejected / archived; timezone + currency drive all interpretation |
| `organization_settings` | QR TTL/refresh, grace minutes, night-diff window, absent-cutoff policy |
| `organization_locations` | Branches; kiosks may be bound to a location |
| `organization_subscriptions` | Optional plan metadata |

### Authentication & permissions
| Table | Purpose |
|---|---|
| `users` | All human accounts. Argon2id `password_hash`; `is_platform_admin` flag; lockout counters; TOTP columns (schema-ready) |
| `organization_memberships` | User ↔ organization link (`status`, optional `employee_id`) — the **only** source of tenant context |
| `roles`, `permissions`, `role_permissions`, `membership_roles` | Seeded RBAC graph |
| `password_reset_tokens` | SHA-256 token hashes, 1-hour expiry, single-use |
| `login_attempts` | Every attempt with IP + reason (uniform failure responses) |
| `user_sessions` | SHA-256 of the PHP session id → enables revocation lists |
| `rate_limit_hits` | Generic sliding-window limiter (login, QR issuance, kiosk scans) |
| `platform_settings` | Platform-level key/value |

### HR
| Table | Purpose |
|---|---|
| `departments`, `positions` | Org-scoped, unique names |
| `employees` | Profile; `uq(organization_id, employee_number)`; optional `user_id` portal link (`uq(organization_id, user_id)`) |
| `employment_records` | **Effective-dated** department/position/type history (`is_current`, `start_date`/`end_date`) — changes open a new record instead of overwriting |
| `compensation_profiles` | **Effective-dated** salary (`monthly`/`daily`/`hourly`, `daily_hours`); payroll resolves the profile effective at period end |
| `compensation_components` | Recurring allowances/bonuses/recurring deductions |
| `employee_documents` | Private file references |

### Schedules
| Table | Purpose |
|---|---|
| `work_schedules`, `work_schedule_days` | Weekly pattern incl. overnight windows (`shift_end <= shift_start`), split shifts (`shift2_*`), per-day break minutes |
| `schedule_breaks` | Optional break definitions |
| `employee_schedule_assignments` | Effective-dated assignment (`is_current`, from/to) — history preserved |
| `schedule_exceptions` | One-day overrides |
| `holidays` | Org calendar: regular / special_non_working / special_working |

### QR & attendance
| Table | Purpose |
|---|---|
| `attendance_kiosks` | Device identity; Argon2id `secret_hash`; `allowed_location_id` binding; revocable |
| `qr_credentials` | **SHA-256 token hash only** (`uq token_hash`), `issued_at`/`expires_at`, single `consumed_at`+`consumed_by_kiosk_id`, status lifecycle active → consumed/expired/revoked |
| `attendance_events` | Immutable raw events (`TIME_IN`/`BREAK_OUT`/`BREAK_IN`/`TIME_OUT`), UTC + local timestamps, `work_date` (org calendar), source `qr`/`manual`/`correction`, voiding preserves the row |
| `daily_attendance` | Derived summary, `uq(org, employee, work_date)`; computed by `DailyAttendanceProcessor` (never hand-edited); status PRESENT/LATE/ABSENT/ON_LEAVE/REST_DAY/HOLIDAY/INCOMPLETE/FOR_REVIEW |
| `attendance_adjustments` | Correction requests incl. **overtime authorization** (`after_snapshot.approved_minutes`); original events are never modified |
| `attendance_exceptions` | Auto-raised (missing_time_out, duplicate_time_in, …) with resolve/dismiss workflow |

### Timesheets
| Table | Purpose |
|---|---|
| `timesheet_periods` | Cutoff ranges; status open → for_approval → approved → locked |
| `timesheet_entries` | Per-employee aggregates per **version** (`uq(period, employee, version)`); approved OT separate from pending |
| `timesheet_day_details` | Frozen per-day snapshot feeding payroll |
| `timesheet_approvals` | Submission/approval history |

### Leave
`leave_types` (org-defined), `leave_balances` (`uq(org, employee, type, year)`; entitled/carried/granted/used/pending/adjusted), `leave_requests` (status + balance movement), `leave_approvals` (history).

### Payroll
| Table | Purpose |
|---|---|
| `payroll_periods` | Ranges; status draft → for_review → for_approval → approved → locked → published (or cancelled) |
| `payroll_rule_sets` | **Versioned, effective-dated** rule configuration (`uq(org, version)`) |
| `payroll_rules` | Per-set rules (code, category, calc_type, JSON `params`, reference source) |
| `statutory_contribution_rules` | SSS / PHILHEALTH / PAGIBIG / BIR_TAX JSON configs + `verified_official` flag |
| `payroll_batches` | One processing run per period; totals; rule_set binding |
| `payroll_items` | Per employee per batch (`uq(batch, employee)`); gross/deductions/net/employer; `snapshot` JSON = immutable inputs |
| `payroll_earning_lines`, `payroll_deduction_lines` | Normalized line items (`share = employee|employer`) |
| `employee_loans`, `loan_installments` | Balance-tracking; installments applied at lock time |
| `payroll_adjustments` | Authorized post-run adjustments |
| `payslips` | `uq(payroll_item_id)`; PDF path; **verification code hash**; publication metadata |

### System
`audit_logs` (org-nullable for platform events, before/after JSON), `notifications` (user inbox), `system_logs`, `file_attachments`, `idempotency_keys`, `migrations`, `announcements`, `email_outbox`.

---

## Tenant isolation design

1. **Membership-sourced context.** `Auth::membership()` re-verifies, per request, that the session's membership is `active` **and** the organization is `active`. `TenantContext::requireOrganizationId()` is the single choke point every controller/repository uses — the org id **never** comes from client input.
2. **Ownership assertions.** `TenantContext::findOwned(table, id)` / `assertOwnership(row, what)` throw `NotFoundException` for foreign rows — deliberately indistinguishable from missing rows to prevent id probing.
3. **Composite constraints.** e.g. `uq(organizations, employee_number)`, `uq(organizations, device_identifier)`, `uq(org, employee, type, year)` guarantee uniqueness *within* a tenant while FKs guarantee the tenant link.
4. **Kiosk scoping.** Scan validation re-checks `qr_credentials.organization_id = kiosk.organization_id` inside the transaction and refuses mismatches.
5. **Storage scoping.** Payslips and documents live under `storage/**/org_{id}/…` and are only served through permission-checked, org-scoped routes (`storage/` is outside the web root).
6. **Testing.** `tests/Integration/TenantIsolationTest.php` exercises cross-tenant lookups, foreign kiosk scans, revoked kiosks, deactivated employees, payroll scoping and payslip lookup.

## Important constraints

- `qr_credentials.token_hash` UNIQUE — replay of an old token hits the same hash row; `status='active' AND expires_at > now` gates consumption in a single conditional UPDATE (atomic single use).
- `daily_attendance uq(org, employee, work_date)` — one summary per business day; overnight shifts share the shift-start date.
- `payroll_items uq(batch_id, employee_id)` — one item per employee per batch; batches are deleted & rebuilt while unlocked, immutable once locked/published.
- `payslips uq(payroll_item_id)` — exactly one payslip per finalized item.
- FKs cascade from `organizations` down to tenant data; deleting an organization removes its private data.
