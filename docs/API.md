# TIMEPULSE API Reference

TIMEPULSE is primarily a server-rendered application; the JSON API covers the operations clients *must* call programmatically (QR issuance, kiosk scanning, heartbeats) plus form endpoints that respond in JSON when requested with `Accept: application/json`.

**Base URL:** the app's public directory, e.g. `http://localhost:8080`.
**Auth:** PHP session cookie (web + kiosk sessions). Kiosk endpoints require a kiosk session (`POST /kiosk/login`).
**CSRF:** every state-changing request requires a token — forms send `_token`, AJAX sends the `X-CSRF-Token` header (available from `<meta name="csrf-token">` or `window.TP.csrfToken`).

## Standard response format

```json
{ "success": true,  "message": "Attendance recorded successfully.", "data": { } }
```

```json
{ "success": false, "message": "The QR credential has expired.", "errors": null }
```

HTTP status codes: `200` OK · `302` redirect (web flows) · `400` business rule · `401` unauthenticated · `403` forbidden · `404` not found (also used for cross-tenant probes) · `419` CSRF mismatch · `422` validation · `429` rate limited · `500` server error (details logged, never returned).

---

## Authentication

| Method | Path | Notes |
|---|---|---|
| GET | `/login` | Login form |
| POST | `/login` | `{email, password}` — progressive lockout after 5 failures |
| POST/GET | `/logout` | Ends the session |
| GET | `/forgot-password` | Always responds identically whether the account exists |
| POST | `/forgot-password` | `{email}` — queues a reset email (1h token) |
| GET/POST | `/reset-password` | `{email, token, password, password_confirmation}` |
| GET/POST | `/register-organization` | Creates an organization in `pending` status + owner account |

## Account

| Method | Path | Notes |
|---|---|---|
| GET/POST | `/account` | Profile (name, phone) |
| POST | `/account/password` | `{current_password, password, password_confirmation}` |
| POST | `/account/sessions/revoke` | `{session_id}` — revoking the current session logs out |
| GET | `/notifications` | HTML page; JSON when `Accept: application/json` (`{html, unread}`) |
| POST | `/notifications/read-all` | Marks all read |

## Dynamic QR (employee)

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/employee/qr` | employee session | QR page (auto-refresh UI) |
| POST | `/api/employee/qr-token` | employee session + CSRF | Issues a credential |

`POST /api/employee/qr-token` response:

```json
{
  "success": true,
  "message": "QR credential issued.",
  "data": {
    "token": "64-hex-chars",           // raw credential (hashed at rest)
    "svg": "<svg ...>",                // ready-to-embed QR of the payload
    "expires_at_utc": "2026-11-28 13:00:30",
    "expires_in": 30,                  // server-enforced TTL seconds
    "refresh_after": 15,               // recommended client refresh
    "server_time_utc": "2026-11-28 13:00:00"
  }
}
```

Rules enforced server-side: max ~20 issues/minute per employee, prior active credentials revoked, TTL clamped to org settings (15–120 s), single use.

## Kiosk

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/kiosk/login` | — | Device login form |
| POST | `/kiosk/login` | CSRF | `{device_identifier, secret}` — creates a restricted kiosk session |
| GET | `/kiosk/scan` | kiosk session | Scanner UI (camera + intent buttons) |
| POST | `/kiosk/api/scan` | kiosk session + CSRF | Submit a scanned credential |
| POST | `/kiosk/api/heartbeat` | kiosk session + CSRF | Liveness ping `{ok, server_time}` |
| GET | `/kiosk/logout` | kiosk session | Ends the kiosk session |

`POST /kiosk/api/scan` request:

```json
{
  "credential": "64-hex-token-or-raw-QR-payload",
  "event_type": "TIME_OUT"          // optional explicit intent
}
```

`event_type` (when present) is one of `TIME_IN | BREAK_OUT | BREAK_IN | TIME_OUT` and is **validated against the state machine** — invalid intents are rejected, never forced through. Omitted → deterministic next event (`TIME_IN → BREAK_OUT → BREAK_IN → TIME_OUT`).

Success response:

```json
{
  "accepted": true,
  "event_type": "TIME_IN",
  "work_date": "2026-11-28",
  "time_local": "2026-11-28 21:07:01",
  "employee_label": "Juan D.",       // masked name (PII minimization)
  "message": "Time In recorded successfully.",
  "state": "INCOMPLETE",
  "server_time": "2026-11-28 13:07:01"
}
```

Rejection examples (all `accepted: false`): expired code, already-used code, unrecognized code, different-organization code, kiosk revoked, employee inactive, invalid transition ("Attendance for this work day is already complete."), rate limited.

## Organization portal (HTML/JSON dual)

Representative endpoints (all require `auth` + `verified_org` + the listed permission; all POSTs require CSRF):

| Area | Endpoints (GET page · POST action) | Permission |
|---|---|---|
| Employees | `/organization/employees` · `/organization/employees` (create), `/{id}` (update), `/{id}/archive`, `/{id}/compensation`, `/{id}/employment`, `/{id}/components`, `/{id}/invite` | `employees.*`, `compensation.manage`, `org.users.manage` |
| Departments/Positions | `/organization/departments`, `/organization/positions` (+ POST create/update) | `departments.manage` |
| Schedules | `/organization/schedules` (+ create/assign/unassign/archive), `/organization/holidays` (+ POST) | `schedules.manage` |
| Kiosks | `/organization/kiosks` (+ register/revoke/reactivate/regenerate-secret) | `kiosks.manage` |
| Attendance | `/organization/attendance`, `/live`, `/employee/{id}`, `/exceptions` (+ resolve), `/manual-event`, `/corrections` (+ approve/reject) | `attendance.*` |
| Timesheets | `/organization/timesheets` (+ create period, `/{id}/generate`, `/submit`, `/approve`, `/reject`, `/lock`) | `timesheets.*` |
| Leave | `/organization/leave` (+ approve/reject/cancel), `/types` (+ CRUD), `/balances/adjust`, `/calendar` | `leave.*` |
| Payroll | `/organization/payroll/periods` (+ create/process/submit/approve/lock/publish/cancel), `/items/{id}`, `/register`, `/rules` (+ create/approve versions), `/loans` (+ create/cancel) | `payroll.*` |
| Payslips | `/organization/payslips`, `/{id}/download` (PDF) | `payslips.publish` |
| Reports | `/organization/reports/{slug}`, `/organization/reports/{slug}/export/{csv\|pdf}` | `reports.view` |
| Users | `/organization/users` (+ invite, `/{id}/roles`, suspend/activate) | `org.users.manage` |
| Audit | `/organization/audit` (filters: action, module, entity, page) | `org.audit.view` |
| Settings | `/organization/settings` (+ POST) | `org.settings.manage` |

## Platform admin

| Method | Path | Permission |
|---|---|---|
| GET | `/platform` | `platform.dashboard` |
| GET | `/platform/organizations`, `/platform/organizations/{id}` | `platform.organizations.view` |
| POST | `/platform/organizations/{id}/approve · reject · suspend · reactivate · archive` | `platform.organizations.manage` |
| GET/POST | `/platform/users` (+ disable/enable/unlock) | `platform.users.*` |
| GET | `/platform/monitoring`, `/platform/security-events`, `/platform/audit`, `/platform/settings` | platform permissions |

## Errors

Validation failures return `422` with a field→messages map; business-rule failures return `400` with a user-facing message; cross-tenant access returns `404` (indistinguishable from a missing record by design); CSRF failures return `419` for JSON clients or a redirect with a flash message for web forms.
