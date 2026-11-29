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
