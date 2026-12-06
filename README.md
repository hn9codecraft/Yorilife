# Yorilife ERP

ERP system for **Yorilife Sciences Pvt. Ltd.** — a React web app backed by a PHP REST API that also serves the **Yorilife Team** mobile app (Android/iOS).

```
Yorilife/
├── frontend/   React 19 + Vite 8 + React Router 7 + Bootstrap 5.3 (web ERP)
├── backend/    PHP 8.3 REST API (no framework), MySQL via PDO
├── mobile/     Yorilife Team employee app (React Native 0.88 + Expo SDK 58)
└── docs/       Sprint plan, architecture, data model, mobile API
```

Current status (2 Dec 2026): **Phase 1 is built on `main` and is not yet released to production.** The mobile app is at Phase 1 (works on Expo web and Expo Go).
Update 6 Dec 2026: **Yorilife Team Phase 3 (notifications) is in review**, stacked on Phase 2. A QA pass on that stack fixes two-way sync (app submit → App Approvals and Bonus Calc; ERP approve and office edits → the phone), the approver rule (managers may act as soon as a product is submitted, through the 10th), and the mobile primary actions. The scenario matrix is [docs/QA_REPORT.md](docs/QA_REPORT.md). Sprints 1–5, Bonus Calc, product rates, Announcements, and App Administration are already on `main`. Since 6 Dec 2026 the Bonus Calc sheet has **no 15th-of-month entry lock**: any month can be saved at any time (the month rate lock stays). Since 6 Dec 2026 the app has **no approval step** (see Yorilife Team below); the approve/reject parts of that QA pass no longer apply.
- **Signing in:** every ERP page requires sign-in, with a server-side session and role-based access. Roles are Super Admin, Admin, Sales Manager, Field Staff (mobile app login) and Sales User. Super Admins and Admins can manage users. The phone app uses a bearer device token.
- **Web ERP screens (sidebar):**
  - **Dashboard:** live figures with Financial year, Month, State, HQ and Employee filters, a monthly trend, top-10 lists, record counts and licence-expiry alerts. Dark mode is the default theme.
  - **Products:** Category, Product and Rate Changes. Only a Super Admin can add a rate, with a reason, from the 1st of a month.
  - **Sales Management:** Bonus Calc (financial-year employee list, then a month sheet with Sec. Qty, Extra Qty and Closing Stock). Sales Entry was removed from this menu.
  - **Sales Office:** Stockist Entry, Employee List, Headquarter List and State List.
  - **Data Import:** Excel import with backup and rollback.
  - **App Administration:** App Approvals, Profile Requests, Password Resets and App Users for the Yorilife Team app.
  - **Announcements** and **System & Audit** (users, audit logs, change history, settings, privacy).
- **Month lock (superseded by the 6 Dec 2026 no-approval change: the 15th lock was removed, any month can be saved at any time; only the rate lock stays):** the previous month can be edited in the ERP until the 15th of the current month. After that it is locked for everyone, Super Admin included.
- **Mobile app (days, approval and ERP-edit rules below are superseded by the 6 Dec 2026 no-approval change; see the Yorilife Team bullet):** employees send Sec. Qty and Closing Stock per stockist and product. They submit on days 1–5, managers approve on days 6–10, and the ERP can edit until the 15th. Approved figures go into Bonus Calc. See [mobile/README.md](mobile/README.md) and [docs/API_MOBILE.md](docs/API_MOBILE.md).
- **Business screens:** Headquarters, managers, stockists, catalogue terms, products, the Master Product Sheet and Bonus Calc are saved in MySQL. App Administration reviews what employees submit in the Yorilife Team app. Announcements (admin) and data import are built.
- **Yorilife Team (`mobile/`):** an employee submits Sec. Qty and Closing Stock per product (both required). There is **no approval step**: Submit writes the two figures straight onto the Bonus Calc line for that stockist, product and month, and the employee can change them and submit again at any time (each re-submit updates the entry and the Bonus Calc line). A draft may hold one value and is never written to Bonus Calc. Extra Qty stays office-only. Managers and Super Admin see a read-only status per product, **Pending** (not started or draft) or **Submitted**, and never see draft figures. Only Super Admin can correct submitted figures (ERP App Administration); that also updates Bonus Calc and notifies the employee and their manager (`entry_edited_by_admin`). There is no submit window, approve window, day-11 escalation or 15th lock in the app; an optional submit deadline is off by default (`backend/config/app_entries.php`). A manager can view the team in the app; they cannot change the employee's numbers or add a comment. The phone has a notification list (English, Gujarati, Hindi) and can register for Expo push. The ERP header bell shows office notices for the signed-in user. See [docs/API_MOBILE.md](docs/API_MOBILE.md) and [mobile/README.md](mobile/README.md).
- **Where the details are:**
  - architecture and security: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md);
  - status and open decisions: [docs/SPRINT_PLAN.md](docs/SPRINT_PLAN.md);
  - tables: [docs/DATA_MODEL.md](docs/DATA_MODEL.md);
  - mobile API: [docs/API_MOBILE.md](docs/API_MOBILE.md);
  - frontend: [frontend/README.md](frontend/README.md);
  - mobile app: [mobile/README.md](mobile/README.md).

## Requirements

| Tool     | Version tested          | Notes                                    |
| -------- | ----------------------- | ---------------------------------------- |
| Node.js  | 24.14.1 (npm 11.11.0)   | Node 20.19+ or 22.12+ required by Vite 8 |
| PHP      | 8.3.30                  | Extensions: `pdo`, `pdo_mysql`, `json`, `mbstring`, `session` (`curl` for tests) |
| Composer | bundled with Laragon    | Autoloading + PHPUnit (dev)              |
| MySQL    | 8.4.3 (Laragon)         | **Required** — sign-in data lives here   |
| Chrome   | any current             | Only for the browser end-to-end tests    |

On this machine PHP is not on `PATH`. Laragon's binary is at
`C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe`. Use the Laragon terminal or add that folder to `PATH`.

## First-time setup

1. **Start MySQL** (Laragon: **Start All**).
2. **Create the databases and an app user.** Use your own strong password, and never use `root` outside local development:

   ```sql
   CREATE DATABASE yorilife_erp      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE yorilife_erp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;  -- automated tests only
   CREATE USER 'yorilife_app'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
   GRANT ALL PRIVILEGES ON yorilife_erp.*      TO 'yorilife_app'@'localhost';
   GRANT ALL PRIVILEGES ON yorilife_erp_test.* TO 'yorilife_app'@'localhost';
   ```

   In production, run migrations with a separate account that has schema rights, and give the app account only `SELECT, INSERT, UPDATE, DELETE`.
3. **Configure the backend:**
   ```bash
   cd backend
   composer install
   cp .env.example .env          # set DB_USERNAME / DB_PASSWORD; see comments for session settings
   php bin/migrate.php --status  # shows target database, existing tables, pending migrations
   php bin/migrate.php           # applies pending migrations (never drops anything; latest is 2026_11_29_000042)
   ```
4. **Create the first Super Admin.** This is a one-time step. The command refuses to run if a Super Admin already exists or the email is taken, and it never accepts the password as a command-line argument:
   ```bash
   php bin/create-admin.php --email=owner@yorilife.in --name="Full Name"
   # prompts for the password twice (12+ characters).
   # On Windows the console shows what you type; alternatively:
   php bin/create-admin.php --email=… --name="…" --password-stdin < password.txt   # then delete the file
   ```
   No default accounts or passwords exist. Further users are created by an administrator on **System & Audit → Users**. Mobile app logins are created when a Sales Office employee is added (the office sees a one-time password once).
5. **Optional demo Sales Office data** (development database only):
   ```bash
   php bin/seed-demo.php
   ```
   Idempotent. Loads Shyam (`ER-M3-001`), four 2nd line managers, four 1st line managers under Shubham, two headquarters, and five stockists. Refuses production and any database name ending in `_test`.

## Running locally

```bash
# Terminal 1 — API
cd backend
php -S localhost:8000 -t public public/index.php      # or: composer serve

# Terminal 2 — web app
cd frontend
npm install
npm run dev                                           # http://localhost:5173 → sign-in page
```

Vite proxies `/api/*` to `http://localhost:8000`, so the browser sees one origin and the session cookie stays first-party.

| URL | Purpose |
| --- | ------- |
| `GET http://localhost:8000/api/health` | API is running (public) |
| `GET http://localhost:8000/api/health/database` | MySQL connectivity, 200 / 503 (public) |

The auth and user endpoints are listed in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md#authentication--authorization).

## Daily jobs

Two commands are needed and safe to run again: a second run does not insert the same notification twice, and retention only marks rows that are not archived yet. Nothing below is installed on a machine by this repository. Set it up on the office PC or the server when you are ready.

Run them from `backend/`, with the same `.env` the API uses. PHP is often not on `PATH` on the Laragon PC; use `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe`.

| Command | When | What it does |
| --- | --- | --- |
| `php bin/announcements-tick.php` | Every minute | Publishes scheduled announcements and notifies the app once |
| `php bin/archive-retention.php` | Once a day (for example 02:00 IST) | Marks old audit rows archived. Refuses a database whose name ends in `_test` |

`bin/app-deadlines.php` is retired (the app has no reminders, escalation or month-lock notices). It now does nothing; remove its scheduled task if one was created.

**Windows Task Scheduler** (the PC clock set to India time):

1. Create a task, **Daily**, repeat every **1 minute** for a duration of **1 day**. Action: start the PHP exe above. Add arguments `bin\announcements-tick.php`. Start in `C:\laragon\www\Yorilife\backend`.
2. Create a task, **Daily**, 02:00. Action arguments `bin\archive-retention.php`. Same start-in folder.

**cron**, when the server clock is UTC (02:00 IST is 20:30 UTC):

```
* * * * * cd /path/to/Yorilife/backend && php bin/announcements-tick.php >> /var/log/yorilife-announcements.log 2>&1
30 20 * * * cd /path/to/Yorilife/backend && php bin/archive-retention.php >> /var/log/yorilife-retention.log 2>&1
```

When the server clock is already `Asia/Kolkata`, use `* * * * *` and `0 2` instead of the UTC times above.

For Apache, point the document root at `backend/public/`; the included `.htaccess` routes everything to `index.php`. In production, serve the web app and `/api` from **the same HTTPS domain**, and set `APP_ENV=production`, which turns on Secure cookies.

## Tests

| Command | What it runs | Needs |
| ------- | ------------ | ----- |
| `cd backend && php vendor/bin/phpunit` | 220 unit and API tests (auth, sessions, CSRF, RBAC, users, business modules, Bonus Calc, rates, announcements, dashboard, mobile API, notifications, the no-approval flow and App Administration), against a PHP server it starts on :8099. One known failure: `SalesEmployeeTest::testManagersAreIndependentAndFollowTheDesignationAbove` (500 instead of 422) | MySQL + `yorilife_erp_test` |
| `cd frontend && npm run lint` | oxlint | — |
| `cd frontend && npm run build` | Production build | — |
| `cd frontend && npm run test:unit` | 134 Node unit tests (safe redirects, parsers, Bonus Calc formulas, the header bell links and other helpers) | — |
| `cd mobile && npm test` | 7 Node tests: submit guards and the notification list in English, Gujarati and Hindi | — |
| `cd frontend && npm run test:e2e` | Browser tests in Chrome (login, route protection, users, hierarchy, products and rates, Bonus Calc, dashboard, announcements, App Administration, imports, viewport widths). Starts an isolated API (:8098, test DB) and Vite (:5174). A few older specs are known to fail (hierarchy, regression, sidebar, products, employees); see [docs/SPRINT_PLAN.md](docs/SPRINT_PLAN.md) | MySQL, Chrome; set `PHP_BIN` if `php` isn't on PATH The branch count on 6 Dec 2026 was 26 tests (login, logout, expiry, route protection, user management, Sprint 2 regression, 7 viewport widths). |

The test suites **wipe users in the test database** before each test. They refuse to run unless the database name ends in `_test`, and they never touch `yorilife_erp`.

On this machine:
```bash
cd frontend
PHP_BIN="C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe" npm run test:e2e
```

## Scheduled jobs (production)

Run `php bin/app-deadlines.php` from `backend/` once a day, around 06:00 IST (Windows Task Scheduler or cron). It sends the day-3 and day-5 reminders, tells Super Admin about missed submissions, and escalates unapproved items from day 11. `php bin/announcements-tick.php` publishes scheduled announcements and expires old ones; run it every minute, one run at a time. Neither job is set up yet on a production host.

## Troubleshooting `/api/health/database`

- `503 … "database_not_configured"`: `DB_DATABASE` or `DB_USERNAME` is empty in `.env`.
- `503 … "database_unavailable"`: the server is unreachable or the credentials are wrong. The real driver error goes to the PHP error log, never to the response.
