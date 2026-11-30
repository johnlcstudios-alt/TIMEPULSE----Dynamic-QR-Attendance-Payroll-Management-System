# TIMEPULSE — Dynamic QR Attendance & Payroll Management System

> *Your Workforce. One Connected System.*

TIMEPULSE is a multi-tenant workforce management platform that centralizes employee management, **dynamic QR attendance monitoring** through registered kiosks, timesheet computation, leave management, and an **integrated payroll engine** with digital payslips.

Organizations manage their own employees, departments, schedules, kiosks, attendance policies and payroll configurations with strict logical data isolation — no organization can access another organization's private data.

---

## Main features

| Area | Capabilities |
|---|---|
| **Multi-tenancy** | Organization registration → platform approval workflow, per-organization timezone/currency, server-enforced tenant isolation on every query |
| **Authentication** | Argon2id password hashing, login throttling with progressive lockout, password reset tokens, session revocation, CSRF protection, per-user session registry |
| **RBAC** | 6 roles (platform admin, org owner, HR admin, payroll officer, department supervisor, employee), 41 permissions, enforced server-side on every route |
| **HR** | Employees, departments, positions, employment history (effective-dated), compensation profiles (effective-dated), recurring allowances, document storage, employee portal invitations |
| **Dynamic QR attendance** | Employee-generated rotating QR credentials (server-issued, hashed at rest, single-use, server-enforced expiry), browser-camera kiosk scanning, atomic credential consumption, server-controlled attendance state machine, overnight-shift handling |
| **Attendance monitoring** | Live dashboard, daily/monthly views, employee history, exception tracking, correction request workflow, manual (audited) event entry |
| **Timesheets** | Period generation from validated attendance, frozen day details, approval workflow, pending-vs-approved overtime separation |
| **Leave** | Org-specific leave types, balances, requests, approvals, calendar, attendance & payroll integration |
| **Payroll** | Effective-dated versioned rule sets, statutory configuration (SSS / PhilHealth / Pag-IBIG / BIR withholding), earnings & deduction lines, loan installments with affordability caps, approval → lock → publish workflow, immutable calculation snapshots |
| **Payslips** | Dompdf PDF generation from stored snapshots (never recalculated), publication workflow, employee self-service downloads |
| **Reports** | 17 database-driven reports with CSV and PDF exports, all tenant-scoped |
| **Platform admin** | Organization approval/suspension, platform users, security events, audit logs, system monitoring |
| **Notifications** | In-app notification center (read/unread), SMTP email queue with `php bin/mail.php` flusher |
| **Audit trail** | Every sensitive action recorded with actor, entity, before/after data and IP |

## Technology stack

- **Backend:** PHP 8.3+ (custom lightweight MVC framework, no heavy dependencies)
- **Database:** MySQL 8 / MariaDB 10.4+ via PDO prepared statements
- **Frontend:** HTML5, CSS3 design system, vanilla JavaScript
- **QR generation:** `bacon/bacon-qr-code` (pure PHP, SVG output)
- **QR scanning:** `html5-qrcode` (browser camera)
- **PDF:** `dompdf/dompdf`
- **Money math:** BCMath decimal arithmetic (`App\Core\Money`) — never floats
- **Testing:** PHPUnit 11

## Requirements

- PHP 8.3+ with extensions: `pdo_mysql`, `openssl`, `mbstring`, `bcmath`, `dom`, `gd` (optional), `zip`
- MySQL 8 / MariaDB 10.4+
- Apache with `mod_rewrite` (XAMPP works out of the box) **or** the PHP built-in server
- Composer (only needed to install vendor libraries; a `composer.phar` workflow is documented below)

## Installation

### 1. Get the dependencies

```bash
# Option A: system composer
composer install

# Option B: download composer.phar next to the project and run:
php composer.phar install
```

Downloaded front-end vendor files (`chart.umd.min.js`, `html5-qrcode.min.js`) are already committed under `public/assets/js/vendor/`.

### 2. Configure the environment

```bash
copy .env.example .env        # Windows
# cp .env.example .env        # Linux/macOS
```

Edit `.env` and set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Generate an app key:

```bash
php -r "echo 'APP_KEY=base64:' . base64_encode(random_bytes(32)) . PHP_EOL;"
```

### 3. Create the database schema

```bash
php bin/db.php create      # creates the database if missing
php bin/migrate.php        # runs all migrations (idempotent)
```

### 4. (Optional but recommended) Load the demonstration data

```bash
php bin/seed.php
```

This seeds: the platform administrator, two complete demo organizations (users, employees, departments, schedules, kiosks, holidays, leave types & balances, loans), a baseline payroll rule set, ~30 days of attendance history, one approved timesheet period and one **published payroll with real PDF payslips** — all generated through the real application services.

### 5. Run the application

**Option A — PHP built-in server (development):**

```bash
php -S localhost:8080 router.php
```

Open <http://localhost:8080>.

**Option B — Apache (XAMPP):** the project folder can be placed under `htdocs`; the web root is the `public/` subdirectory:

```
http://localhost/TIMEPULSE----Dynamic-QR-Attendance-Payroll-Management-System/public/
```

The bundled `public/.htaccess` routes all requests through `public/index.php`. For production, point the VirtualHost `DocumentRoot` at `public/`.

### How to start the system (using `start.bat`)

The easiest way to start TIMEPULSE on Windows is using the included `start.bat` script. It handles everything automatically:

1. **Double-click `start.bat`** in the project root folder (or run it from Command Prompt / PowerShell).

2. **What `start.bat` does automatically:**
   - Verifies PHP is installed and available in PATH
   - Starts MariaDB/MySQL if it's not already running
   - Waits for MariaDB to be ready (up to 30 seconds)
   - Starts the PHP web server on port 8080
   - Prints all login credentials and URLs

3. **Open your browser and go to:**
   ```
   http://localhost:8080/login
   ```

4. **Log in** using any of the demo accounts listed below.

5. **Keep the `start.bat` window open** — closing it stops the PHP server.

> **Tip:** All demo accounts, kiosk device credentials, and quick-start steps are printed directly in the `start.bat` window when it runs, so you don't need to keep the README open.

---

### How to start the system (without using `start.bat`)

If you prefer to start the system manually instead of using `start.bat`, follow these steps:

#### Step 1: Start MariaDB/MySQL

If MariaDB is not already running, start it:

**Windows (XAMPP):**
```cmd
"C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
```
Or use the XAMPP Control Panel to start MySQL.

**macOS / Linux:**
```bash
# Using system service
sudo service mysql start
# or
sudo systemctl start mysql
# or
sudo systemctl start mariadb
```

Verify it's running:
```bash
mysql -u root -p -e "SELECT 1;"
```

#### Step 2: Start the PHP web server

From the project root directory:

```bash
cd /path/to/TIMEPULSE----Dynamic-QR-Attendance-Payroll-Management-System
php -S 0.0.0.0:8080 router.php
```

This starts the PHP built-in web server on port 8080. Keep this terminal window open — closing it stops the server.

#### Step 3: Open the application

Open your browser and go to:

```
http://localhost:8080/login
```

#### Step 4: Log in

Use any of the demo accounts listed in the Demo accounts section below. For example:

- **Platform admin:** `admin@timepulse.local` / `Admin@12345`
- **Org A owner:** `owner@northgate.test` / `Owner@12345`

#### To stop the system

Press `Ctrl+C` in the terminal window where PHP is running. To stop MariaDB, use your system's service manager or the XAMPP Control Panel.

---

### 6. Run the automated test suite

```bash
php vendor/phpunit/phpunit/phpunit        # or: composer test / vendor/bin/phpunit
```

Tests run against a separate `timepulse_test` database (created automatically). See [docs/TESTING.md](docs/TESTING.md).

## Demo accounts

> All demo passwords are test-only. **Change them before any production use** — demo accounts are created with `must_change_password` off for convenience, and the seeded statutory rates are marked *unverified*.

| Portal | Email | Password |
|---|---|---|
| Platform administrator | `admin@timepulse.local` | `Admin@12345` |
| Org A (Northgate Logistics) owner | `owner@northgate.test` | `Owner@12345` |
| Org A HR administrator | `hr@northgate.test` | `Hr@12345` |
| Org A payroll officer | `payroll@northgate.test` | `Payroll@12345` |
| Org A supervisor + employee | `supervisor@northgate.test` | `Supervisor@12345` |
| Org A employee (QR demo) | `juan.delacruz@northgate.test` | `Employee@12345` |
| Org B (Brew Haven Coffee) owner | `owner@brewhaven.test` | `Owner@54321` |
| Org B HR / payroll | `hr@brewhaven.test` / `payroll@brewhaven.test` | `BrewHr@12345` / `BrewPay@12345` |
| Org B employee (QR demo) | `sofia.reyes@brewhaven.test` | `BrewEmp@12345` |

**Demo kiosks** (log in at `/kiosk/login`):

| Organization | Device ID | Secret |
|---|---|---|
| Northgate Logistics | `northgate-main-lobby` | `Kiosk@North1` |
| Northgate Logistics | `northgate-wh-gate` | `Kiosk@North2` |
| Brew Haven Coffee | `brewhaven-front` | `Kiosk@Brew1` |

**QR demo flow:** sign in as an employee → *My Attendance QR* → a fresh QR appears and auto-refreshes → sign in to a kiosk of the same organization → scan the QR with the camera → the kiosk displays the server-validated result. `Auto` mode cycles Time In → Break Out → Break In → Time Out; specific intent buttons are available.

## Configuration reference (`/.env`)

| Key | Purpose |
|---|---|
| `DB_*` | Database connection |
| `SESSION_LIFETIME` | Idle session timeout in seconds (default 7200) |
| `SESSION_SECURE_COOKIES` | `auto` / `true` / `false` — Secure flag policy |
| `MAIL_ENABLED` + `MAIL_*` | SMTP settings; when disabled, emails queue in `email_outbox` |
| `QR_REFRESH_SECONDS`, `QR_TTL_SECONDS` | Defaults (org settings override, bounded 10–60 / 15–120) |
| `KIOSK_SCAN_RATE_PER_MINUTE` | Per-kiosk scan rate limit |

## CLI tools

| Command | Purpose |
|---|---|
| `php bin/migrate.php` | Run pending migrations |
| `php bin/db.php create\|reset\|drop\|export` | Database lifecycle |
| `php bin/seed.php [Seeder]` | Run all (or one) seeders |
| `php bin/mail.php` | Flush queued emails over SMTP |
| `php vendor/phpunit/phpunit/phpunit` | Run the test suite |

## Troubleshooting

| Symptom | Fix |
|---|---|
| *“Database connection failed”* | Check `.env` DB settings and that MySQL/MariaDB is running |
| 404 on every route (Apache) | Ensure `mod_rewrite` is enabled and `AllowOverride All` is set for the app directory |
| QR page shows "Network problem" | Confirm the kiosk/portal origin matches the app URL; check `storage/logs/app.log` |
| Kiosk camera black | Browsers require HTTPS (or `localhost`) for camera access |
| Payslip PDF missing | Org-side payslip page regenerates on demand from the stored snapshot; check `storage/payslips/` is writable |
| Emails not arriving | SMTP is off by default; configure `MAIL_*` and run `php bin/mail.php`, or read the `email_outbox` table |
| Locked out after failed logins | 5 failures → 5–30 min progressive lock; a platform admin can clear it from *Platform Users* |

## Project layout

```
TIMEPULSE/
├── app/            # Core framework, modules (controllers), services, middleware
├── config/         # Navigation & app config
├── database/       # Migrations (SQL) and seeders
├── docs/           # DATABASE / ARCHITECTURE / API / PAYROLL_RULES / SECURITY / TESTING
├── public/         # Web root (index.php, assets)
├── resources/      # Views (plain PHP templates), email templates
├── routes/         # web.php / api.php / kiosk.php route definitions
├── storage/        # Logs, private files, payslips (not web-accessible)
├── tests/          # PHPUnit suite (Unit / Feature / Security / Integration)
└── vendor/         # Composer dependencies
```

## Documentation

- [docs/DATABASE.md](docs/DATABASE.md) — schema, relationships, isolation design
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — request lifecycle, module map, attendance & payroll processing
- [docs/API.md](docs/API.md) — JSON endpoints and response format
- [docs/PAYROLL_RULES.md](docs/PAYROLL_RULES.md) — calculation design, configuration, official-source verification checklist
- [docs/SECURITY.md](docs/SECURITY.md) — threat model and controls
- [docs/TESTING.md](docs/TESTING.md) — test suite and manual QA scenarios

## Known limitations (honest disclosure)

- **Statutory rates are functional but unverified.** SSS/PhilHealth/Pag-IBIG/BIR tables shipped in the seeder are realistic placeholders flagged `verified_official = 0`. Validate against official sources (see [docs/PAYROLL_RULES.md](docs/PAYROLL_RULES.md)) before production payroll runs.
- **Email** requires SMTP configuration; without it, messages queue in the database (no silent pretending).
- **Location verification of kiosk scans** is limited to kiosk↔location assignment binding (no GPS tracking by design).
- **Two-factor authentication** is schema-ready (`users.totp_*`) but not yet enabled in the UI.
