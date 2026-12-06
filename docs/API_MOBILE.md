# Yorilife Team mobile API (v1)

Phase 3 backend for the Yorilife Team app. All cutoffs are India Standard Time (Asia/Kolkata). The API returns codes/keys (for example notification `type`) rather than localised sentences. The phone app renders English, Gujarati and Hindi. The phone's system tray, when push is configured, uses a short English sentence because the operating system cannot wait for the app's language files.

Base path: `/api/mobile/v1`. Authenticated routes send `Authorization: Bearer ylt_…`. There is no CSRF header on bearer calls. Rate limits apply to login and forgot-password (same lockout window as ERP).

ERP App Administration routes (session + CSRF) are listed at the end.

## Mobile auth

| Method | Path | Auth | Purpose |
| --- | --- | --- | --- |
| POST | `/api/mobile/v1/auth/login` | public | `{ email, password, deviceName? }` → `{ token, apiToken, mustChangePassword, user }` |
| POST | `/api/mobile/v1/auth/logout` | bearer | Revoke the current token |
| GET | `/api/mobile/v1/auth/devices` | bearer | Active devices for this login (`id`, `name`, `current`). No token value or prefix |
| POST | `/api/mobile/v1/auth/logout-device` | bearer | `{ tokenId }` revoke one device token. Other devices stay signed in |
| GET | `/api/mobile/v1/auth/me` | bearer | Current user + employee profile |
| POST | `/api/mobile/v1/auth/change-password` | bearer | `{ currentPassword, newPassword }` (required after a one-time password) |
| POST | `/api/mobile/v1/auth/forgot-password` | public | `{ email }` always returns `{ accepted: true }`. Creates a request for office / Super Admin; no SMS or email is sent yet |

A one-time password must be changed before any other mobile endpoint will work (`password_change_required`).

## Month, stockists, figures

The open month is always the **previous calendar month**. There is **no approval step**, no submit window, no approve window, no day-11 escalation and no 15th lock in the app: the employee can submit, change and re-submit the open month at any time, and every submit writes Sec. Qty and Closing Stock straight to Bonus Calc (`bonus_calc_lines`, Extra Qty untouched). One switch in `backend/config/app_entries.php` can add a submit deadline (`submit_deadline_enabled`, default `false`; `submit_deadline_day`, default `3`, clamped 1–28, the day of the following month, inclusive, India date). With the switch off there is no deadline and nothing locks. With it on, after the deadline `canSubmit`/`canEdit` are false and save/submit return 409 `submit_closed`. A future month can never be submitted. The ERP Bonus Calc sheet has no entry lock either (the day-15 cutoff was removed on 6 Dec 2026): `PUT /api/bonus-calc/{fy}/{employeeId}/{month}` saves any month at any time and never returns 409 `month_locked`; only the rate lock (`rateLocked`, month has ended) remains.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/mobile/v1/month` | `{ month, summary }`. `month` = `{ financialYear, month, monthStart, label, today, submitDeadline, deadline: { enabled, day }, readOnly, canSubmit }` (`submitDeadline` is null when the switch is off). `summary` is role-scoped for Home: `{ managesTeam, ownStockists, hasOwnSales }`, plus `teamEmployees` and `teamStockists` for a manager. `hasOwnSales` is true when that person has a stockist or a sales entry. The old keys `locked`, `approveDeadline`, `entryLockDate`, `deadlines`, `canApprove`, `escalationOpen`, `windows` are gone |
| GET | `/api/mobile/v1/stockists` | Stockists assigned to the signed-in employee |
| GET | `/api/mobile/v1/stockists/{id}/products` | `{ month, stockistId, products }`. Each product: `{ id, name, code, packagingUnit, rates: { mrp, ptr, pts, scheme, netRate }, canEdit, entry }`. `entry` is null when nothing is saved, otherwise `{ id, financialYear, month, salesEmployeeId, stockistId, productId, secQty, closingStock, status, submittedAt, officeEditedAt, canEdit }` with `status` `draft` or `submitted` (old approved rows, and old rejected rows that have both values, show as `submitted`). The employee always sees their own draft values |
| PUT | `/api/mobile/v1/entries` | Save a draft `{ stockistId, productId, secQty?, closingStock? }` → `{ entry }`. One value is enough. A draft is never written to Bonus Calc. A product that is already submitted is changed with Submit, not a draft: 409 `already_submitted` |
| POST | `/api/mobile/v1/entries/submit` | `{ stockistId, productId, secQty, closingStock }` → `{ entry }` (`status: "submitted"`). Both values are required: a missing value (also not on the saved draft) returns 422 `validation_failed` with `details.fields.secQty` / `details.fields.closingStock`. Writes both values to the Bonus Calc line (creates it with the month's rates, or updates Sec. Qty and Closing Stock; Extra Qty is never touched; Change History records the diff). Submitting again with different values updates the entry and the Bonus Calc line (audit `resubmit`). Submitting again with the same values changes nothing (it only re-syncs Bonus Calc if that line differs). No notification is sent |
| GET | `/api/mobile/v1/team` | `{ month, members }`: the signed-in manager's downward team for the open month. Each member: `{ id, name, employeeCode, designation, stockistCount, status, counts: { pending, submitted } }` over every assigned stockist × active product. `status` is `submitted` only when every slot is submitted, otherwise `pending`. An employee with no reports gets `members: []` |
| GET | `/api/mobile/v1/team/{employeeId}` | Read-only. `{ month, employee, readOnly: true, stockists: [{ id, name, code, products }] }`. Each product is the same shape as the Entry list with `canEdit: false` and `status` `pending` or `submitted`. For a pending product `entry.secQty` and `entry.closingStock` are null (draft values are never shown to managers). There is no `canApprove`, `canReject`, `disabledReason`, `disabledCode`, `canApproveEmployee`, `approveWindow` or `history` any more |
| GET | `/api/mobile/v1/summary/bonus` | Bonus Calc figures (from `bonus_calc_lines`, not app entries) for the Home boxes. See **Bonus Calc summary** below |
| GET | `/api/mobile/v1/team/{employeeId}/bonus-months` | The same month-wise Bonus Calc list for one employee: yourself or someone on your downward team. Anyone else gets 403 `not_team` |

Removed (404): `POST /api/mobile/v1/entries/{id}/approve`, `POST /api/mobile/v1/entries/{id}/reject`, `POST /api/mobile/v1/entries/bulk-approve`, `GET` and `POST /api/mobile/v1/entries/{id}/comments`.

Stored statuses are `draft` and `submitted` (old `approved` / `rejected` rows are mapped as above, never migrated). Extra Qty is office-only and is never written from the app.

`GET /api/mobile/v1/auth/me` includes `managesTeam`. The app shows the Team tab only when that is true. There are no comments on a product: managers and Super Admin only see Pending / Submitted, and they never approve, reject or change figures (except Super Admin via the ERP edit route). Sec. Total Value and Sec. Sales Value are not stored; they are computed the same way as Bonus Calc.

## Bonus Calc summary

These two endpoints read **Bonus Calc** (`bonus_calc_lines`), the sheet the office works from. They do not read app entries, so draft app quantities never show up here. Submitted figures do, because Submit writes them to Bonus Calc.

- **Financial year** is the current April to March year (`financialYear`, for example `2026-27`).
- **Only completed months** are returned: every month of that year before the current month, in order from April. In April the list is empty. March of the previous year never appears, and neither does the current month or any later month. "Today" follows the app clock (India time), so the list grows by one on the 1st of each month.
- Each month is **Sec. Qty** and **Closing Stock** summed across all stockists and products of that employee for that month. **A NULL (nothing typed) counts as 0**, and a month with no Bonus Calc lines at all is returned as `0.00`. No status is filtered: Bonus Calc has no draft or final flag, every saved line counts.
- `totals.secQty` is the sum of the months. `totals.closingStock` is the **plain sum of every month's Closing Stock** (not the last month's value).
- Quantities are strings with two decimals, like the other mobile figures.

`GET /api/mobile/v1/summary/bonus` (signed-in employee or manager):

```json
{
  "success": true,
  "data": {
    "financialYear": "2026-27",
    "months": [
      { "month": 4, "monthStart": "2026-04-01", "label": "Apr 2026", "secQty": "15.00", "closingStock": "3.00" },
      { "month": 5, "monthStart": "2026-05-01", "label": "May 2026", "secQty": "0.00", "closingStock": "0.00" }
    ],
    "totals": { "secQty": "18.50", "closingStock": "7.00" },
    "isManager": true,
    "team": {
      "totals": { "secQty": "38.50", "closingStock": "12.00" },
      "employees": [
        { "employeeId": 12, "name": "Kiran Patel", "code": "ABM-001", "designation": "ABM", "isSelf": true, "secQty": "20.00", "closingStock": "5.00" },
        { "employeeId": 14, "name": "Neha Desai", "code": "BO-100", "designation": "BO", "isSelf": false, "secQty": "18.50", "closingStock": "7.00" }
      ]
    }
  }
}
```

(`months` is shortened here; it has one item per completed month.) `months` and `totals` always describe the signed-in person, so an employee's Home reads them directly. `isManager` is true when someone reports to the caller. Only then is `team` present:

- `team.employees` lists everyone below the manager in the downward hierarchy (same scope as `GET /api/mobile/v1/team`), ordered by name, with their year totals (`secQty`, `closingStock`) over the completed months. The manager is added **first**, with `isSelf: true`, only when they have sales of their own: an assigned stockist or at least one Bonus Calc line in this financial year.
- `team.totals` is the whole team **plus the manager themselves**, for the manager's Home boxes. It matches the sum of the rows in `team.employees` (the manager's own figures are always included in it, and are zero when the manager has no sales).

`GET /api/mobile/v1/team/{employeeId}/bonus-months`:

```json
{
  "success": true,
  "data": {
    "financialYear": "2026-27",
    "employee": { "employeeId": 14, "name": "Neha Desai", "code": "BO-100", "designation": "BO", "isSelf": false },
    "months": [ { "month": 4, "monthStart": "2026-04-01", "label": "Apr 2026", "secQty": "15.00", "closingStock": "3.00" } ],
    "totals": { "secQty": "18.50", "closingStock": "7.00" }
  }
}
```

A manager may open themselves and their downward team (Super Admin and App Admin can open anyone, as on the team screens). Anyone else gets 403 `not_team`; an id that does not exist gets 404 for those who may see everyone.

## Notifications, push, announcements, profile

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/mobile/v1/notifications` | `?unread=1&limit=50`. Each item has `type` (code) + `payload` |
| POST | `/api/mobile/v1/notifications/{id}/read` | Mark one as read |
| POST | `/api/mobile/v1/notifications/read-all` | Mark all as read |
| POST | `/api/mobile/v1/push-tokens` | `{ token, platform, deviceName? }` register an Expo push token for this device login |
| DELETE | `/api/mobile/v1/push-tokens` | `{ token }` remove it. Signing out this device also removes the token stored for that login |
| GET | `/api/mobile/v1/notification-preferences` | Push on/off for each category. A missing row means push is on |
| PUT | `/api/mobile/v1/notification-preferences` | `{ category, pushEnabled }`. Muting push still stores the in-app row |
| GET | `/api/mobile/v1/announcements` | Published company-wide announcements, plus any targeted at this ERP user |
| GET | `/api/mobile/v1/announcements/{id}` | Detail |
| GET | `/api/mobile/v1/profile` | Profile + any pending change request |
| POST | `/api/mobile/v1/profile/change-requests` | `{ firstName?, lastName?, phone?, email? }` — applied only after ERP approval |
| POST | `/api/mobile/v1/profile/photo` | Multipart field `photo` (JPEG or PNG, max 5 MB). Applied immediately |

`GET /api/mobile/v1/notifications` also returns `unreadCount` (every unread row, not only the page).

Notification type codes created now: `entry_edited_by_admin`, `office_edit`, `announcement_published`, `login_closed`, `password_reset_requested`, `password_reset_completed`, `profile_change_requested`, `profile_change_approved`, `profile_change_rejected`.

No longer created (old rows are still listed and can be marked read): `entry_submitted`, `entry_approved`, `entry_rejected`, `entry_comment`, `reminder_day3`, `reminder_day5`, `missed_submit`, `entry_escalated`, `entry_escalated_manager`, `month_locked`.

`entry_edited_by_admin` (category `entries`) is sent to the employee and to their manager (the nearest filled manager above them) when Super Admin corrects submitted figures:

```json
{
  "id": 81,
  "type": "entry_edited_by_admin",
  "payload": {
    "entryId": 412,
    "salesEmployeeId": 14,
    "employeeName": "Neha Desai",
    "stockistId": 7,
    "stockistName": "Jay Medico",
    "productId": 3,
    "productName": "Yori Tablet",
    "financialYear": "2026-27",
    "month": 11,
    "monthLabel": "Nov 2026",
    "old": { "secQty": "10.00", "closingStock": "4.00" },
    "new": { "secQty": "12.00", "closingStock": "5.50" }
  },
  "read": false,
  "readAt": null,
  "createdAt": "2026-12-06T10:15:00Z"
}
```

Push categories (mute in Profile): `entries`, `announcements`, `profile`, `account`, `deadlines`.

Who is told:

| Event | Who |
| --- | --- |
| Super Admin corrects submitted figures | The employee and their manager (`entry_edited_by_admin`) |
| Office edits Sec. Qty / Closing Stock on Bonus Calc for a submitted product | The employee (`office_edit`); the app entry is updated too |
| Submit or re-submit | Nobody (there is no approval) |
| New or scheduled announcement, once it is published | App logins when it is company-wide, plus any ERP user named as a recipient |
| Profile request approved or rejected | The employee |
| Password reset completed | The employee. The new password is not in the notice |

There are no reminders, missed-submit notices, escalations or month-lock notices any more. `app_notifications.dedupe_key` (migration `000043`) still stops a repeated job inserting the same row twice.

## ERP bell

Session + CSRF, any signed-in ERP user. The list is only office types for that user: `profile_change_requested`, `password_reset_requested`, plus old `entry_submitted`, `entry_escalated`, `entry_escalated_manager`, `missed_submit`, `month_locked` rows (no longer created, still readable).

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/notifications` | `?unread=1&limit=20`. Includes `unreadCount` |
| POST | `/api/notifications/{id}/read` | Mark one read |
| POST | `/api/notifications/read-all` | Mark the office notices read |

## Expo push

Push is off until `.env` sets `EXPO_PUSH_ENABLED=true`. Optional `EXPO_ACCESS_TOKEN` is Expo's access token (never commit it). The app registers a token only when `EXPO_PUBLIC_EAS_PROJECT_ID` or `extra.eas.projectId` is set. FCM and APNs keys stay in the Expo project, not in this repo.

If push is off, the project id is missing, or Expo rejects the token, the in-app list is still written. A `DeviceNotRegistered` reply revokes that device token.

Expo Go on Android (SDK 53 and later, including this app's SDK 58) cannot receive remote pushes. iOS Expo Go can, once a project id is set. An Android development build (`eas build --profile development`) can receive pushes without a store listing. Store accounts are not required for that.

## Scheduler

```
php bin/announcements-tick.php
php bin/archive-retention.php
```

`announcements-tick.php` every minute. (`app-deadlines.php` is retired and does nothing.) `archive-retention.php` once a day; it refuses a database whose name ends in `_test` and only sets `archived_at` where it is still null.

Windows Task Scheduler and cron lines are in the root README. This repository does not install either one.

## ERP (session) routes for App Administration

Permission `app.approve` (field staff, Admin, Super Admin; read-only status) or `app.admin` (Admin, Super Admin). The PATCH edit route needs only a session; the service allows Super Admin only.

| Method | Path | Purpose |
| --- | --- | --- |
| PATCH | `/api/app/admin/entries/{id}` | Super Admin only: correct a submitted entry. See below |
| GET | `/api/app/admin/profile-requests` | Pending profile change requests (ERP page App Administration > App Requests, Profile tab) |
| POST | `/api/app/admin/profile-requests/{id}/approve` | Apply the fields to the employee record |
| POST | `/api/app/admin/profile-requests/{id}/reject` | `{ comment? }` |
| GET | `/api/app/admin/reset-requests` | Pending forgot-password requests (ERP page App Administration > App Requests, Password tab) |
| POST | `/api/app/admin/reset-requests/{id}/complete` | Issues a new one-time password (returned once) |
| POST | `/api/sales-employees/{id}/app-login` | Create or reset the employee's app login; returns `{ oneTimePassword, userId }` |

# YE-25 App Administration (ERP)

Office screens under **App Administration** use the existing session cookie and CSRF (`X-CSRF-Token` on PATCH/POST). Permissions: `app.approve` (name kept) for the read-only status overview and detail; `app.admin` for profile requests, password resets and the app-user directory. Managers with `app.approve` see only their downward team. There is **no approval step**: status is read-only, Pending or Submitted. Only Super Admin can correct submitted figures.

## Endpoints added

- `GET /api/app/admin/overview` — employee+month rollup, status counts, filter options (`monthStart`, `financialYear`+`month`, `status`, `employeeId`, `managerId`, `stockistId`, `headquartersId`). `status` accepts `pending` or `submitted`. Each product slot (assigned stockist × active product) is Pending (no row, or a draft) or Submitted (status `submitted`; old `approved`; old `rejected` with both figures). An employee row is `submitted` only when every slot is submitted, otherwise `pending`.

```json
{
  "month": { "financialYear": "2026-27", "month": 11, "monthStart": "2026-11-01", "label": "Nov 2026", "today": "2026-12-06", "submitDeadline": null, "deadline": { "enabled": false, "day": 3 }, "readOnly": false, "canSubmit": true },
  "counts": { "employees": 12, "pending": 5, "submitted": 7, "slots": 240, "productPending": 31, "productSubmitted": 209 },
  "employees": [
    { "employeeId": 14, "employeeName": "Neha Desai", "employeeCode": "BO-100", "designation": "BO", "managers": [], "stockists": [], "status": "pending", "slotCount": 20, "counts": { "pending": 1, "submitted": 19 }, "financialYear": "2026-27", "month": 11, "monthStart": "2026-11-01" }
  ],
  "options": { "months": [], "employees": [], "managers": [], "stockists": [], "headquarters": [] }
}
```

  `isLate`, `isEscalated`, `filledCount` and the `notStarted` / `draft` / `approved` / `rejected` / `late` / `escalated` filters are gone.
- `GET /api/app/admin/employees/{id}/months/{year}/{month}` — `{ month, employee, managers, canEdit, counts: { total, pending, submitted }, stockists: [{ stockist, products }] }`. Top-level `canEdit` is true for Super Admin. Each product: `{ product: { id, name, code, packagingUnit, rates }, entry, status, extraQty, canEdit }`, `status` `pending` or `submitted`, `canEdit` true only for Super Admin on a submitted product, `extraQty` from Bonus Calc. `entry` is null when nothing is saved; otherwise the same entry shape as the app with `canEdit: false`, and for a pending (draft) product `secQty` / `closingStock` are null. No `canApprove`, `canReject`, `disabledReason`, `history`, `canApproveEmployee` or `approveWindow`.
- `PATCH /api/app/admin/entries/{id}` — **Super Admin only** (anyone else 403 `forbidden`). Body `{ "secQty": "12", "closingStock": "5.5" }`, both required (422 `validation_failed`, `details.fields`). Only a submitted entry (including old approved / rejected-with-both rows) can be edited: 409 `not_submitted` for a draft, 404 `not_found` for an unknown id. Updates the entry (status unchanged, `office_edited_at/by` set) and the Bonus Calc line (Extra Qty untouched, Change History diff), writes audit `app` / `admin_edit` with old and new values, and notifies the employee and their manager with `entry_edited_by_admin`. Same values → `changed: false`, nothing written, no notice. Response:

```json
{ "success": true, "data": { "entry": { "id": 412, "financialYear": "2026-27", "month": 11, "salesEmployeeId": 14, "stockistId": 7, "productId": 3, "secQty": "12.00", "closingStock": "5.50", "status": "submitted", "submittedAt": "2026-12-03T06:30:00Z", "officeEditedAt": "2026-12-06T10:15:00Z", "canEdit": false }, "changed": true } }
```
- `GET /api/app/admin/profile-requests?status=pending|approved|rejected|all` — each request includes `changes: [{ field, label, from, to }]`.
- `GET /api/app/admin/reset-requests?status=` — all statuses (pending still default when omitted).
- `GET /api/app/admin/users?status=&q=` — login directory (`active`, `mustChangePassword`, `disabled`, `noLogin`, `noEmail`).
- `POST /api/app/admin/users/{id}/reveal-otp` — Super Admin only, only while `must_change_password` is set. Audited (`otp_reveal` + Change History hidden→revealed; the password is never stored in the audit details).

`POST /api/sales-employees/{id}/app-login` and completing a reset still issue a one-time password. The JSON includes `oneTimePassword` only for Super Admin. Other admins are told to ask a Super Admin to reveal it.

Removed (404): `GET /api/app/admin/queue`, `POST /api/app/admin/entries/{id}/approve`, `POST /api/app/admin/entries/{id}/reject`, `GET` and `POST /api/app/admin/entries/{id}/comments`.

## One-time passwords

Encrypted at rest in `app_one_time_secrets` with AES-256-GCM. The key is auto-created at `backend/storage/app-otp.key` (gitignored). `.env` is not used. The secret is cleared when the employee chooses their own password. Import a bulk-provision CSV (never prints passwords):

```
php bin/import-app-otps.php backups/ye24-app-logins-yorilife_erp-YYYY-MM-DD-HHMMSS.csv
```
