# PAAR — Patient Adherence and Appointment Reminder System

> A web-based system that helps small and medium-sized Kenyan healthcare facilities automate medication reminders, manage appointments, and track patient adherence — built with PHP, MySQL, and vanilla JavaScript.

**Live demo:** https://paarsys.gt.tc/paar &nbsp;|&nbsp; 

---

## Features

### Hospital Administrator
- Add patients manually or approve self-registered patients
- Assign medications with frequency: once / twice / three times daily, or weekly
- Schedule and manage appointments
- Monitor adherence per patient or across the entire facility
- Analytics: 14-day adherence trend, appointment attendance breakdown, top medications by missed doses
- Send broadcast in-app notifications to all patients
- Export adherence records as CSV
- Full audit log of all administrative actions

### Patient
- View today's medication schedule with one-tap **Confirm taken**
- View upcoming and past appointments
- Personal adherence history with 14-day chart and 30-day statistics
- Adherence streak counter
- In-app notification inbox
- Automated email and in-app reminders for upcoming doses and appointments

### Reminder Engine (`cron.php`)
- Sends medication reminders for doses due within the next 60 minutes
- Sends appointment reminders for visits within the next 24 hours
- Auto-marks expired doses as missed after a 1-hour grace period
- Logs every action to `logs/reminders.log`

---

## Tech Stack

| Layer       | Technology                         |
|-------------|------------------------------------|
| Backend     | PHP 8.2+, procedural                 |
| Database    | MySQL 5.7+ / 8.0+ (utf8mb4)        |
| Frontend    | HTML5, CSS3, Vanilla JavaScript    |
| Charts      | Chart.js (CDN)                     |
| Email       | PHPMailer over Gmail SMTP          |
| Reminders   | Cron-compatible `cron.php` script  |

No external APIs. No SMS gateway. No AI features. No framework dependencies.

---

## Folder Structure

```
paar/
├── index.php                  Marketing landing page
├── login.php                  Sign-in (rate-limited, audited)
├── register.php               Patient self-registration
├── forgot_password.php        Request a password-reset link
├── reset_password.php         Set a new password via emailed token
├── logout.php                 Session termination
├── cron.php                   Reminder engine (run every five minutes)
│
├── config.php                 Safe defaults + override loader (committed)
├── config.local.example.php   Template for real secrets — copy and edit
├── config.local.php           Your real secrets (git-ignored)
├── database.php               PDO connection helper
├── paar_db.sql                Fresh schema without default credentials
├── README.md                  This file
│
├── admin/                     Administrator pages (incl. audit_log.php)
├── patient/                   Patient pages
├── includes/
│   ├── auth_check.php         Session, CSRF, RBAC, helpers
│   ├── security.php           Audit log, login lockout, reset tokens
│   ├── mailer.php             Shared PHPMailer wrapper
│   ├── header.php             <head> + .app wrapper
│   ├── footer.php             Closing tags + global modal mount
│   ├── sidebar_admin.php      Admin navigation
│   └── sidebar_patient.php    Patient navigation
├── assets/
│   ├── css/style.css          Complete custom stylesheet
│   ├── js/main.js             Validation, sortable tables, modal, etc.
│   └── img/                   Logo and screenshots
├── vendor/
│   └── phpmailer/             PHPMailer library
└── logs/                      reminders.log, mailer.log, audit_fallback.log
```

---

## Setup

### Requirements
- PHP **8.2+** with extensions: `pdo_mysql`, `openssl`, `mbstring`
- MySQL **5.7+** or **8.0+**
- Apache (XAMPP / MAMP / LAMP) or PHP's built-in server for local testing
- An SMTP account for outbound email (Gmail App Password, Mailtrap, etc.)

### 1. Install the code

Copy the entire `paar/` folder into your web server's document root.

- **XAMPP (Windows / Linux):** `/path/to/htdocs/paar`
- **MAMP / XAMPP (macOS):** `/Applications/XAMPP/xamppfiles/htdocs/paar`
- **LAMP:** `/var/www/html/paar`

### 2. Create the database

```bash
mysql -u root -p -e "CREATE DATABASE paar_db CHARACTER SET utf8mb4"
mysql -u root -p paar_db < paar_db.sql
```

Use a new database only. No default login is installed.

**Upgrading from the original schema** — Back up first, pause writes and cron,
then test on a copy. In a single MySQL session set the clinic timezone
(`SET time_zone='+03:00';` for Nairobi) and enable strict SQL mode.
Check for null slot indices, invalid dates, and duplicate medication/patient/slot/day
records before running `SOURCE migrations/001_doses.sql;`, `SOURCE migrations/002_reminders.sql;`, `SOURCE migrations/003_history.sql;` then `SOURCE migrations/004_references.sql;` once each. Stop on errors.
DDL commits implicitly. Restore the backup before retrying. Legacy dates are inferred
from the old event timestamp. No missing historical outcomes are invented.
Never run migrations on a fresh schema.

### 3. Create a dedicated MySQL user (production)

```sql
CREATE USER 'paar_app'@'localhost' IDENTIFIED BY 'CHANGE_ME_strong_password';
GRANT SELECT, INSERT, UPDATE, DELETE ON paar_db.* TO 'paar_app'@'localhost';
FLUSH PRIVILEGES;
```

Use the dedicated credentials in the local configuration below.

### 4. Configure secrets

`config.php` ships with safe defaults only and is committed to git. Real secrets live in `config.local.php`, which is git-ignored.

```bash
cp config.local.example.php config.local.php
```

Edit `config.local.php` with your actual values:

```php
return [
    'SITE_URL'        => 'https://paar.example.com/paar',
    'DB_HOST'         => 'localhost',
    'DB_PORT'         => 3306,
    'DB_NAME'         => 'paar_db',
    'DB_USER'         => 'paar_app',
    'DB_PASS'         => 'CHANGE_ME',

    'MAIL_HOST'       => 'smtp.gmail.com',
    'MAIL_PORT'       => 587,
    'MAIL_USERNAME'   => 'you@example.com',
    'MAIL_PASSWORD'   => 'your_app_password',
    'MAIL_ENCRYPTION' => 'tls',
    'MAIL_FROM'       => 'no-reply@example.com',
    'MAIL_FROM_NAME'  => 'PAAR Reminders',

    'ADMIN_EMAIL_OTP' => false, // Enable after testing email delivery.
];
```

Debugging is disabled by default. Set LOG_PATH outside the web root in production and restrict access to logs, SQL and local configuration files.

### 5. Install PHPMailer

Install the locked library from a clean checkout with Composer. The release ZIP includes the installed dependency. Keep administrator email verification disabled until SMTP is verified.

```bash
composer install --no-dev --no-plugins --no-scripts
composer audit --locked
```

### 6. Gmail App Password

Gmail blocks standard-password SMTP. Generate an App Password at https://myaccount.google.com/apppasswords (requires 2FA). Use the 16-character result as `MAIL_PASSWORD`.

### 7. First login

Run `php bin/create-admin.php admin@example.org` with your real administrator email. Save the generated password securely and change it on first login. Open `http://localhost/paar/` in your browser, sign in as admin, and either add a patient manually or approve a self-registered one under **Pending Approvals**.

---

## Configuring the Cron Job

The reminder engine is designed to run **every five minutes**.

### Linux / macOS

```bash
crontab -e
```

```cron
*/5 * * * * /usr/bin/php /var/www/html/paar/cron.php >/dev/null 2>&1
```

### macOS XAMPP

```cron
*/5 * * * * /Applications/XAMPP/xamppfiles/bin/php /Applications/XAMPP/xamppfiles/htdocs/paar/cron.php >/dev/null 2>&1
```

### Windows (Task Scheduler)

1. **Create Basic Task** — trigger: Daily, repeat every 5 minutes for 1 day
2. Action: Start a program
   - Program: `C:\xampp\php\php.exe`
   - Arguments: `C:\xampp\htdocs\paar\cron.php`

### Manual run (development)

```bash
php /path/to/paar/cron.php
```

The worker accepts CLI execution only. In-app notices are stored
once. SMTP failures are retried on the next eligible run after 10 and 20 minutes
(up to three attempts, only while relevant). Run every five minutes for timely retries.
A single database worker processes reminders. SMTP itself cannot guarantee exactly-once
delivery after a crash. Monitor terminal failures in the reminders table and job logs.
Appointments use the stored due time (24 hours before the visit). Medication reminders
use MEDICATION_WINDOW_MINUTES (60 by default). DOSE_GRACE_MINUTES defaults to 60.
A patient may record a dose from its scheduled time through the end of the clinic day.

## Security

| Control | Implementation |
|---|---|
| Bcrypt password hashing | `register.php`, `add_patient.php`, `security.php` |
| `password_verify()` on login | `login.php` |
| Minimum 8-character passwords | `MIN_PASSWORD_LENGTH` constant, enforced client and server |
| Brute-force lockout (5 attempts / 15 min sliding window) | `login.php`, `security.php` |
| Forgot / reset password (single-use, time-bound, hashed tokens) | `forgot_password.php`, `reset_password.php` |
| Audit log | `security.php`, `admin/audit_log.php` |
| PDO prepared statements | Every database query |
| `htmlspecialchars()` output encoding via `e()` helper | `auth_check.php` |
| `session_regenerate_id(true)` on login | `login.php` |
| Hardened session cookie (HttpOnly, SameSite=Lax, Secure on HTTPS) | `auth_check.php` |
| Role-based access control | `require_role()` on every protected page |
| CSRF token on every form | `csrf_field()` / `verify_csrf()` |
| Input validation (email, date, phone, enums) | All POST handlers |
| Secrets isolated in git-ignored `config.local.php` | `config.php` loader |
| CLI-only worker | `cron.php` |

### Production hardening checklist

- Confirm `DEBUG` resolves to `false` on the production host
- Place `config.local.php` outside the docroot if your host allows it
- Use HTTPS (Let's Encrypt or host-managed cert)
- Change the generated administrator password
- Use a dedicated MySQL user with DML privileges only (see step 3 above)

---

## End-to-End Smoke Test

1. Import `paar_db.sql`
2. Log in with the administrator credentials you created
3. Add a patient using your own email address
4. Assign a medication before its next scheduled time
5. Schedule an appointment for tomorrow
6. Log out, log in as the patient
7. Check that a future dose is marked Upcoming and Confirm taken appears at its scheduled time
8. Run the cron engine:
   ```bash
   php /path/to/paar/cron.php
   ```
9. Check `logs/reminders.log` for queued, sent, and missed counts
10. Verify new entries in the patient's Notifications inbox and an email in their inbox

---

## Regression checks

For dose tests, select a separate database whose name ends in `_test`, import
the current schema, and run `php tests/doses.php` with CREATE TEMPORARY TABLES
permission. The test writes to connection-local copies and sends no messages.

On staging, use synthetic accounts and a test SMTP inbox. Verify that a blank
single recipient sends nothing, a chosen patient receives exactly one message,
and broadcast requires confirmation. Replay the same submission to check deduplication.
Compare visits 23 and 40 hours away. Only the first should trigger an email.
Disconnect SMTP, repeat cron before the retry time, then restore it and verify one
inbox notification. Test invalid appointment and treatment dates, slow page
navigation with reduced motion, and session renewal before timeout.

## Troubleshooting

**"Database connection failed"** — verify `DB_*` values in `config.local.php` and confirm MySQL is running: `mysql -u <DB_USER> -p paar_db`

**"CSRF validation failed"** — the session expired or a stale form was submitted. Re-open the page and try again.

**No emails sending** — check `logs/reminders.log` for `Mail SKIPPED` (PHPMailer not installed) or `Mail ERROR` (SMTP failure). For Gmail, confirm you are using an App Password, not your account password.

**Charts not rendering** — open the browser console. The Chart.js CDN must be reachable. Use View chart data if the CDN is unavailable.

**Inter font not loading** — the Google Fonts CDN must be reachable. The system falls back to system sans-serif gracefully.

---

## Author

**Philip Ndege** — Computer Science, Kabarak University, Kenya, 2026.

## Handover

Read [free-host operations](docs/free-host.md) for the manual dose check, follow-up and service checks.

See [staff and patient instructions](docs/guide.md), [privacy review](docs/privacy-review.md), [release and rollback](docs/release.md), [recovery](docs/recovery.md) and [scheduled jobs](docs/worker.md). The current free hosting plan cannot run the worker. Never promise automatic delivery until the clinic verifies its scheduler.

For integration tests use a clean checkout, PHP 8.3, Node 24, Composer install, playwright-core 1.66.1 and Chrome. Set CHROME_PATH, DB_USER and DB_PASS for an empty disposable paar_test database on 127.0.0.1 port 33971. Run node tests/archive.cjs and node tests/run.cjs. Use a new empty database each time. See .github/workflows/checks.yml.
