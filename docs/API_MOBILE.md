# Yorilife Team mobile API (v1)

Phase 3 backend for the Yorilife Team app. All cutoffs are India Standard Time (Asia/Kolkata). The API returns codes/keys (for example notification `type`) rather than localised sentences. The phone app renders English, Gujarati and Hindi. The phone's system tray, when push is configured, uses a short English sentence because the operating system cannot wait for the app's language files.

Base path: `/api/mobile/v1`. Authenticated routes send `Authorization: Bearer ylt_…`. There is no CSRF header on bearer calls. Rate limits apply to login and forgot-password (same lockout window as ERP).

ERP App Administration routes (session + CSRF, for a later UI) are listed at the end.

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

The open month is always the **previous calendar month**, including after the 15th: the app still shows that month and the employee's figures, but it is **read-only**. Figures are editable only in the day-1–5 submit window, or in a rejected product's 2-day resubmit window (capped by the 15th). Managers approve on days 6–10. ERP can still edit until the existing 15th lock, then the month is locked for everyone (the app keeps showing it).

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/mobile/v1/month` | Open month, deadlines (`submitDay` 5, `approveDay` 10, `officeCloseDay` 15), and a role-scoped `summary` for Home. A manager's summary adds `teamEmployees` and `teamStockists`. An employee summary does not. `hasOwnSales` is true when that person has a stockist or a sales entry. |
| GET | `/api/mobile/v1/stockists` | Stockists assigned to the signed-in employee |
| GET | `/api/mobile/v1/stockists/{id}/products` | Active products (rates read-only) plus this employee's figures, status, `canEdit`, and `comments` on each product |
| PUT | `/api/mobile/v1/entries` | Save a draft `{ stockistId, productId, secQty, closingStock }` |
| POST | `/api/mobile/v1/entries/submit` | Submit one product (both quantities required). After day 5, only a rejected product can be submitted, and only until `resubmitUntil`. Sending the same quantities again for a product that is already submitted returns that entry and does not notify the approver a second time. A different quantity returns 409 `already_submitted` |
| GET | `/api/mobile/v1/team` | The signed-in manager's downward team for the open month, with status counts. An employee with no reports gets `members: []` |
| GET | `/api/mobile/v1/team/{employeeId}` | Read-only stockists and products for one team member. `canEdit` is always false. A manager cannot change the employee's Sec. Qty or Closing Stock. Each product also has `canApprove`, `canReject`, `disabledReason` (English) and `disabledCode` (`not_submitted`, `not_approver`, `approve_window_closed`, `month_locked`, `escalated`) for the signed-in manager. The top level has `canApproveEmployee` and `approveWindow` `{ open, reason, label }`. Each product also has `history`, the dated, read-only history oldest first: `{ kind, at, actorName, actorRole, note }` with `kind` `submitted` (plus `isResubmission`), `approved`, `rejected` (`note` is the reason) or `comment`, and `actorRole` `employee`, `manager` or `super_admin`. The app opens it from the product status badge |
| POST | `/api/mobile/v1/entries/{id}/approve` | Manager approval from the app (permission `app.approve`). Same service and rules as the ERP route: only the immediate manager, only on days 6–10 of the following month. Writes Sec. Qty and Closing Stock to `bonus_calc_lines` (Extra Qty untouched) and notifies the employee (`entry_approved`). 409 `approve_window_closed` outside the window, 409 `not_submittable` when the product is not (or no longer) submitted, 403 `not_approver` for anyone else (including from day 11, when only Super Admin can act in the ERP) |
| POST | `/api/mobile/v1/entries/{id}/reject` | `{ comment }` required (1–1000 characters), same rules as approve. Reopens only that product for 2 days (capped by the 15th) and notifies the employee (`entry_rejected` with `resubmitUntil`) |
| POST | `/api/mobile/v1/entries/bulk-approve` | `{ ids }` → `{ approved, failed: [{ id, code, message }] }`. Used by Approve All on the Team member screen |
| GET | `/api/mobile/v1/entries/{id}/comments` | Comments on one product |
| POST | `/api/mobile/v1/entries/{id}/comments` | `{ body }` — notifies the employee or the approver |

Statuses: `draft`, `submitted`, `approved`, `rejected`. Extra Qty is office-only and is never written from the app.

`GET /api/mobile/v1/auth/me` includes `managesTeam`. The app shows the Team tab only when that is true. A manager's comment on `POST /api/mobile/v1/entries/{id}/comments` notifies the employee (`entry_comment`). The employee sees comments read-only. The immediate manager approves or rejects in the app on days 6–10 (the same rules as ERP App Administration). From day 11 only Super Admin can approve, in the ERP, until the 15th. The status stays `submitted` until someone approves. Approved Sec. Qty and Closing Stock are written to `bonus_calc_lines`. Extra Qty already on that line is left as it is. Sec. Total Value and Sec. Sales Value are not stored; they are computed the same way as Bonus Calc.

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

Notification type codes: `entry_submitted`, `entry_approved`, `entry_rejected` (payload includes `resubmitUntil`), `entry_comment`, `office_edit`, `announcement_published`, `reminder_day3`, `reminder_day5`, `missed_submit`, `entry_escalated`, `entry_escalated_manager`, `month_locked`, `login_closed`, `password_reset_requested`, `password_reset_completed`, `profile_change_requested`, `profile_change_approved`, `profile_change_rejected`.

Push categories (mute in Profile): `entries`, `announcements`, `profile`, `account`, `deadlines`.

Who is told:

| Event | Who |
| --- | --- |
| Entry approved, rejected, or commented on | The employee. A rejection includes the resubmit date. An `entry_comment` payload includes `authorName`, `productName`, `snippet`, `productId`, `stockistId` and `entryId`. An employee comment tells the approver |
| New or scheduled announcement, once it is published | App logins when it is company-wide, plus any ERP user named as a recipient |
| Profile request approved or rejected | The employee |
| Password reset completed | The employee. The new password is not in the notice |
| Day-3 and day-5 reminders | Employees who still have a product to submit, on that India date only |
| Missed submit | Super Admin, once, for an employee who submitted nothing after day 5 |
| Escalation | Super Admin, and the manager when there is one, from 00:00 IST on day 11 |
| Month lock | Each app login and Super Admin, the first daily run on or after the 15th |

A repeated job does not insert the same row again. Deadline events and `app_notifications.dedupe_key` (migration `000043`) both enforce that.

## ERP bell

Session + CSRF, any signed-in ERP user. The list is only office types for that user: `entry_submitted`, `entry_escalated`, `entry_escalated_manager`, `missed_submit`, `profile_change_requested`, `password_reset_requested`, `month_locked`.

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
php bin/app-deadlines.php
php bin/announcements-tick.php
php bin/archive-retention.php
```

`app-deadlines.php` once a day around 06:00 IST. `announcements-tick.php` every minute. `archive-retention.php` once a day; it refuses a database whose name ends in `_test` and only sets `archived_at` where it is still null.

Windows Task Scheduler and cron lines are in the root README. This repository does not install either one.

## ERP (session) routes for App Administration

Permission `app.approve` (field staff, Admin, Super Admin) or `app.admin` (Admin, Super Admin).

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/app/admin/queue` | Submitted items the caller may approve |
| POST | `/api/app/admin/entries/{id}/approve` | Write Sec. Qty + Closing Stock to `bonus_calc_lines` (does not change Extra Qty) |
| POST | `/api/app/admin/entries/{id}/reject` | `{ comment }` required. That product reopens for 2 days (capped by the 15th lock) |
| GET/POST | `/api/app/admin/entries/{id}/comments` | Read or add a comment |
| GET | `/api/app/admin/profile-requests` | Pending profile change requests (ERP page App Administration > App Requests, Profile tab) |
| POST | `/api/app/admin/profile-requests/{id}/approve` | Apply the fields to the employee record |
| POST | `/api/app/admin/profile-requests/{id}/reject` | `{ comment? }` |
| GET | `/api/app/admin/reset-requests` | Pending forgot-password requests (ERP page App Administration > App Requests, Password tab) |
| POST | `/api/app/admin/reset-requests/{id}/complete` | Issues a new one-time password (returned once) |
| POST | `/api/sales-employees/{id}/app-login` | Create or reset the employee's app login; returns `{ oneTimePassword, userId }` |

# YE-25 App Administration (ERP)

Office screens under **App Administration** use the existing session cookie and CSRF. Permissions: `app.approve` for the approval queue and detail; `app.admin` for profile requests, password resets and the app-user directory. Managers with `app.approve` see only their downward team.

## Endpoints added

- `GET /api/app/admin/overview` — employee+month rollup, status counts, filter options (`monthStart`, `financialYear`+`month`, `status`, `employeeId`, `managerId`, `stockistId`, `headquartersId`).
- `GET /api/app/admin/employees/{id}/months/{year}/{month}` — every assigned stockist × active product, quantities, rates, Extra Qty from Bonus Calc, comments, `canApprove` / `canReject` / `disabledReason`, and the same `history` per product. The response also has `counts` `{ total, missing, draft, submitted, approved, rejected, late }` over all stockists of the employee. History is recorded in `app_entry_events` from migration 000045 on (older rows are backfilled from the latest submit, approve and reject on the entry).
- `POST /api/app/admin/entries/bulk-approve` `{ ids }`
- `POST /api/app/admin/entries/bulk-reject` `{ ids, comment }` (comment required)
- `GET /api/app/admin/profile-requests?status=pending|approved|rejected|all` — each request includes `changes: [{ field, label, from, to }]`.
- `GET /api/app/admin/reset-requests?status=` — all statuses (pending still default when omitted).
- `GET /api/app/admin/users?status=&q=` — login directory (`active`, `mustChangePassword`, `disabled`, `noLogin`, `noEmail`).
- `POST /api/app/admin/users/{id}/reveal-otp` — Super Admin only, only while `must_change_password` is set. Audited (`otp_reveal` + Change History hidden→revealed; the password is never stored in the audit details).

`POST /api/sales-employees/{id}/app-login` and completing a reset still issue a one-time password. The JSON includes `oneTimePassword` only for Super Admin. Other admins are told to ask a Super Admin to reveal it.

Existing `GET /api/app/admin/queue` and single approve/reject/comment routes are unchanged.

## One-time passwords

Encrypted at rest in `app_one_time_secrets` with AES-256-GCM. The key is auto-created at `backend/storage/app-otp.key` (gitignored). `.env` is not used. The secret is cleared when the employee chooses their own password. Import a bulk-provision CSV (never prints passwords):

```
php bin/import-app-otps.php backups/ye24-app-logins-yorilife_erp-YYYY-MM-DD-HHMMSS.csv
```
