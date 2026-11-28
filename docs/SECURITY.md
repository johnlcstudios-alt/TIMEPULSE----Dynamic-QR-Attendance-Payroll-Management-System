# TIMEPULSE Security

## Threat model

| Asset | Threats | Primary controls |
|---|---|---|
| QR credentials | Replay, theft, sharing, forgery, expiry bypass | 256-bit CSPRNG tokens, SHA-256 at rest, 15–120 s server-enforced TTL, atomic single-use consumption (conditional UPDATE under row lock), prior-credential revocation, org binding |
| Kiosks | Spoofed devices, revoked devices, scan flooding | Argon2id device secrets, revocable status checked per request, per-kiosk rate limit, location binding |
| Tenant data | Cross-org reads/writes via id manipulation | Membership-sourced tenant context, ownership assertions throwing 404, composite unique keys, org-scoped storage, cross-tenant tests |
| Payroll | Unauthorized access, tampering with finalized runs, wrong rates | Permission matrix, preparer/approver separation, immutable snapshots, state machine (lock/publish), rule-set versioning |
| Sessions | Hijacking, fixation | HttpOnly/SameSite=Lax/Secure(auto) cookies, id regeneration on login, DB-backed session registry with revocation, idle timeout |
| Accounts | Brute force, enumeration, phishing resets | Argon2id, progressive lockout, uniform error messages, single-use hashed reset tokens (1 h), login attempt log |
| Inputs | SQLi, XSS, CSRF | PDO prepared statements only, `e()` output escaping everywhere, per-request CSRF token (forms `_token`, AJAX `X-CSRF-Token`), `SameSite=Lax` |
| Files | Exposure of private documents/payslips | `storage/` outside web root, downloads only through permission-checked org-scoped routes |
| Secrets | Leakage via errors/logs | Debug off in production, exceptions logged server-side, raw tokens/passwords never logged |

## Authentication controls

- **Hashing:** `password_hash(..., PASSWORD_ARGON2ID)` (fallback to bcrypt automatically if unavailable).
- **Lockout:** per-account counter; at 5 failures a 5–30 minute lock applies (progressive). Per-IP login limiter (30/min).
- **Password policy:** minimum 8 chars, ≥1 letter and ≥1 digit, enforced at registration, reset and change; `must_change_password` forces a banner until rotated.
- **Reset:** token = 32 random bytes, only the SHA-256 is stored, 1-hour expiry, single use; resetting revokes all sessions and always responds identically for unknown emails.
- **Session registry:** `user_sessions` stores the SHA-256 of the PHP session id; every request verifies the record exists and is not revoked — disabling a user or suspending an organization terminates sessions immediately.

## Tenant isolation

- `TenantContext` resolves the organization **only** from the verified `organization_memberships` row (active membership + active organization), never from request data.
- All tenant queries filter by `organization_id` from context; single-row fetches go through `findOwned()` which throws `NotFoundException` on mismatch (indistinguishable from a missing row).
- Kiosk scans re-verify `qr_credentials.organization_id = kiosk.organization_id` inside the consuming transaction.
- Payslip and document downloads verify ownership (employee self-download checks `employee_id`; org download checks org id).
- Verified by `tests/Integration/TenantIsolationTest.php` (cross-tenant employee/payroll/payslips, foreign-kiosk scans, revoked kiosks, deactivated employees).

## QR & kiosk security

1. Credential = 32 CSPRNG bytes (hex). Payload contains **only** `{version, type, credential}` — no PII in the QR image.
2. Only `SHA-256(token)` is stored; the token appears in exactly one response to the owning employee session.
3. Expiry is server-side; the browser countdown is cosmetic. Expired credentials flip to `expired` on first touch.
4. Consumption: `UPDATE qr_credentials SET status='consumed' … WHERE token_hash=? AND status='active' AND expires_at>now` — one row, once, under `SELECT … FOR UPDATE` inside the scan transaction.
5. Scans run the state machine server-side; the kiosk may express *intent* but cannot force an invalid transition.
6. Kiosk secrets are Argon2id-hashed, regenerable, and revocation is enforced on every request (not at login time only).

## Payroll security

- Permissions: `payroll.view/process/review/approve`, `payslips.publish` — demo roles separate the officer from the approver.
- Finalized payroll is immutable: locked/published batches are excluded from reprocessing deletes; corrections happen via traceable `payroll_adjustments`.
- Every item stores a **snapshot** (compensation profile, rule-set version, inputs, applied rates) and normalized earning/deduction lines; payslips render from the snapshot.
- Payslip verification codes are random 24-byte values stored hashed; the payslip PDF embeds a QR of the payslip number + code prefix for manual verification only.

## Privacy & data minimization

- Kiosk success screens show masked names (`Juan D.`), never full profiles or salaries.
- QR payloads, logs and audit records never contain raw tokens or passwords.
- Only work-relevant employee fields are collected; no biometrics or continuous location tracking (kiosk location binding is organizational, not GPS).
- Retention: soft deletes (`deleted_at`) keep employment history; organizations can be archived and their data cascades only on hard delete.

## Deployment hardening checklist

1. Serve over HTTPS; set `SESSION_SECURE_COOKIES=true`.
2. Point the web root at `public/`; deny access to `app/`, `config/`, `database/`, `resources/`, `routes/`, `storage/`, `tests/`, `bin/`, `vendor/` (the bundled `.htaccess` blocks these when the docroot is the project root).
3. Set `APP_DEBUG=false` in production.
4. Create a dedicated least-privilege DB user (no DDL rights at runtime).
5. Change every demo credential; delete or fence the demo organizations.
6. Verify all statutory rates (see [PAYROLL_RULES.md](PAYROLL_RULES.md)) and approve a verified rule set.
7. Schedule `php bin/mail.php` (cron) for the email queue and database dumps into `storage/backups/`.
8. Review `/platform/security-events` and audit logs regularly; keep `APP_KEY` secret and rotated only with re-encryption planning.
