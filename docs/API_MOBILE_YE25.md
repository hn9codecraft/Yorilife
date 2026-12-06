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
