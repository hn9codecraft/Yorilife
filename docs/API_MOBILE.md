# Yorilife Team mobile API (v1)

Phase 0 backend for the Yorilife Team app. All cutoffs are India Standard Time (Asia/Kolkata). The API returns codes/keys (for example notification `type`) rather than localised sentences; English, Gujarati and Hindi UI copy will live in the app later.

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
| GET | `/api/mobile/v1/month` | Open month (always previous calendar month), deadlines, `canSubmit` / `canApprove` / `locked` / `readOnly` |
| GET | `/api/mobile/v1/stockists` | Stockists assigned to the signed-in employee |
| GET | `/api/mobile/v1/stockists/{id}/products` | Active products (rates read-only) plus this employee's figures, status, and `canEdit` |
| PUT | `/api/mobile/v1/entries` | Save a draft `{ stockistId, productId, secQty, closingStock }` |
| POST | `/api/mobile/v1/entries/submit` | Submit one product (both quantities required). After day 5, only a rejected product can be submitted, and only until `resubmitUntil`. Sending the same quantities again for a product that is already submitted returns that entry and does not notify the approver a second time. A different quantity returns 409 `already_submitted` |
| GET | `/api/mobile/v1/team` | The signed-in manager's downward team for the open month, with status counts. An employee with no reports gets `members: []` |
| GET | `/api/mobile/v1/team/{employeeId}` | Read-only stockists and products for one team member. `canEdit` is always false. A manager cannot change the employee's Sec. Qty or Closing Stock |
| GET | `/api/mobile/v1/entries/{id}/comments` | Comments on one product |
| POST | `/api/mobile/v1/entries/{id}/comments` | `{ body }` — notifies the employee or the approver |

Statuses: `draft`, `submitted`, `approved`, `rejected`. Extra Qty is office-only and is never written from the app.

`GET /api/mobile/v1/auth/me` includes `managesTeam`. The app shows the Team tab only when that is true. A manager's comment on `POST /api/mobile/v1/entries/{id}/comments` notifies the employee (`entry_comment`). The employee sees comments read-only. Approval itself stays in ERP App Administration (days 6–10 for the immediate manager, then Super Admin until the 15th). Approved Sec. Qty and Closing Stock are written to `bonus_calc_lines`. Extra Qty already on that line is left as it is. Sec. Total Value and Sec. Sales Value are not stored; they are computed the same way as Bonus Calc.

## Notifications, push, announcements, profile

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/mobile/v1/notifications` | `?unread=1&limit=50`. Each item has `type` (code) + `payload` |
| POST | `/api/mobile/v1/notifications/{id}/read` | Mark one as read |
| POST | `/api/mobile/v1/notifications/read-all` | Mark all as read |
| POST | `/api/mobile/v1/push-tokens` | `{ token, platform, deviceName? }` register an Expo push token |
| DELETE | `/api/mobile/v1/push-tokens` | `{ token }` |
| GET | `/api/mobile/v1/announcements` | Published company-wide announcements, plus any targeted at this ERP user |
| GET | `/api/mobile/v1/announcements/{id}` | Detail |
| GET | `/api/mobile/v1/profile` | Profile + any pending change request |
| POST | `/api/mobile/v1/profile/change-requests` | `{ firstName?, lastName?, phone?, email? }` — applied only after ERP approval |
| POST | `/api/mobile/v1/profile/photo` | Multipart field `photo` (JPEG or PNG, max 5 MB). Applied immediately |

Notification type codes include: `entry_submitted`, `entry_approved`, `entry_rejected`, `entry_comment`, `office_edit`, `reminder_day3`, `reminder_day5`, `missed_submit`, `entry_escalated`, `entry_escalated_manager`, `login_closed`, `password_reset_requested`, `profile_change_requested`, `profile_change_approved`, `profile_change_rejected`.

## ERP (session) routes for App Administration

Permission `app.approve` (field staff, Admin, Super Admin) or `app.admin` (Admin, Super Admin).

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/app/admin/queue` | Submitted items the caller may approve |
| POST | `/api/app/admin/entries/{id}/approve` | Write Sec. Qty + Closing Stock to `bonus_calc_lines` (does not change Extra Qty) |
| POST | `/api/app/admin/entries/{id}/reject` | `{ comment }` required. That product reopens for 2 days (capped by the 15th lock) |
| GET/POST | `/api/app/admin/entries/{id}/comments` | Read or add a comment |
| GET | `/api/app/admin/profile-requests` | Pending profile change requests |
| POST | `/api/app/admin/profile-requests/{id}/approve` | Apply the fields to the employee record |
| POST | `/api/app/admin/profile-requests/{id}/reject` | `{ comment? }` |
| GET | `/api/app/admin/reset-requests` | Pending forgot-password requests |
| POST | `/api/app/admin/reset-requests/{id}/complete` | Issues a new one-time password (returned once) |
| POST | `/api/sales-employees/{id}/app-login` | Create or reset the employee's app login; returns `{ oneTimePassword, userId }` |

## Scheduler

```
php bin/app-deadlines.php
```

Run once a day in the India morning (for example 06:00 IST). Sends day-3 and day-5 reminders, notifies Super Admin of missed day-5 submissions, and escalates unapproved items from 00:00 IST on day 11.

# YE-25 App Administration (ERP)

Office screens under **App Administration** use the existing session cookie and CSRF. Permissions: `app.approve` for the approval queue and detail; `app.admin` for profile requests, password resets and the app-user directory. Managers with `app.approve` see only their downward team.

## Endpoints added

- `GET /api/app/admin/overview` — employee+month rollup, status counts, filter options (`monthStart`, `financialYear`+`month`, `status`, `employeeId`, `managerId`, `stockistId`, `headquartersId`).
- `GET /api/app/admin/employees/{id}/months/{year}/{month}` — every assigned stockist × active product, quantities, rates, Extra Qty from Bonus Calc, comments, `canApprove` / `canReject` / `disabledReason`.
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
