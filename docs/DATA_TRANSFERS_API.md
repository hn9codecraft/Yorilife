# Import & Export (CSV) API — data transfers

Backend for the Import & Export screen. One history table (`data_transfers`, migration
`2026_12_12_000048_data_transfers.sql`) records every import and export run for 9 modules.

## Access

- Every route needs a signed-in **Super Admin or Admin** (permission `data_transfers.manage`).
  Sales Manager / Sales User / app logins get **403 `forbidden`**; no session gets **401 `unauthenticated`**.
- Every **POST** needs the session CSRF token in `X-CSRF-Token` (403 `csrf_token_invalid` otherwise).
- JSON responses use the normal envelope `{ success, data }` / `{ success: false, error: { code, message, details } }`.
  Validation errors are 422 `validation_failed` with `error.details.fields` (for example `fields.file`).

## Routes

| Method | Path | Returns |
|---|---|---|
| GET | `/api/data-transfers/modules` | JSON: `{ modules: [...], maxBytes, maxRows }` |
| GET | `/api/data-transfers/sample/{module}` | CSV file `sample-{module}.csv` (headers + 2-3 example rows) |
| POST | `/api/data-transfers/import/{module}/preview` | JSON `{ preview }` — nothing is saved |
| POST | `/api/data-transfers/import/{module}/commit` | JSON `{ import }`, HTTP 201 |
| POST | `/api/data-transfers/export/{module}` | CSV file + `X-Transfer-Id` header |
| GET | `/api/data-transfers/history` | JSON page of history items |
| GET | `/api/data-transfers/{id}/download` | the stored CSV (`?type=errors` = the error CSV) |

Unknown module → 404 `not_found`.

### CSV file responses (sample, export, download)

`Content-Type: text/csv; charset=UTF-8`, `Content-Disposition: attachment; filename="..."`,
`Cache-Control: no-store`, `Access-Control-Expose-Headers: Content-Disposition, X-Transfer-Id, X-Row-Count`.
Export and download also send `X-Transfer-Id`; export sends `X-Row-Count`.
Every file starts with a UTF-8 BOM and uses CRLF lines. Cells starting with `= + - @`, tab or CR get a
leading `'` (formula-injection guard; the import removes it again, so an export can be re-imported).
Cells of 6+ digits (phone, pincode) carry a leading tab inside quotes so Excel keeps them as text.
Web: `fetch(..., { method: 'POST', headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/json' }, body })`
→ `res.blob()`, file name from `Content-Disposition`, history id from `X-Transfer-Id`.

### Upload (preview and commit)

- Recommended: `multipart/form-data` with field **`file`** (.csv or .txt, max 5 MB, max 5000 data rows).
  Optional form fields: `financialYear` (2026-27 or 2026-2027) and `month` (1-12 or a month name) —
  only used by `bonus_calc` when a row's cell is blank. They may also be sent in the query string.
- Also accepted: JSON `{ "csv": "<text>", "fileName": "x.csv", "financialYear"?, "month"? }` (JSON body limit 64 KB).
- Header names are matched case-insensitively ("Employee Code" = `employee_code`). Required columns must exist
  (422 `fields.file` = "Missing columns: ..."). Unknown columns are ignored with a warning; `line` and `errors`
  (from an error CSV) are ignored silently. Semicolon-separated files and Windows-1252 (Excel "CSV") are read too.
- A **blank optional cell keeps the saved value** on an existing record (empty on a new one).

### Preview response — `data.preview`

```json
{
  "module": "states", "fileName": "states.csv",
  "counts": { "total": 4, "valid": 2, "invalid": 2, "toCreate": 1, "toUpdate": 1, "unchanged": 0 },
  "columns": ["name", "code"], "importColumns": ["name", "code"],
  "previewRows": [ { "row": 2, "action": "create|update|unchanged|error", "label": "Kerala", "data": { "name": "Kerala", "code": "KL" }, "messages": [] } ],
  "previewTruncated": false,
  "errors": [ { "row": 4, "field": "name", "message": "This field is required.", "data": { "name": "", "code": "XX" } } ],
  "errorsTruncated": false,
  "warnings": []
}
```
`row` is the line number in the file (header = 1). `field` is a CSV column, or `record` for a whole-row error.
Rows are validated by saving them through the real services inside a transaction that is rolled back, so
`toCreate` / `toUpdate` and cross-row dependencies are exact.

### Commit response — `data.import` (HTTP 201)

```json
{
  "transferId": 12, "module": "states", "fileName": "states.csv",
  "status": "completed | completed_with_errors | failed",
  "counts": { "total": 4, "created": 1, "updated": 1, "unchanged": 0, "failed": 2 },
  "errors": [ { "row": 4, "field": "name", "message": "...", "data": {...} } ], "errorsTruncated": false,
  "warnings": [],
  "downloadUrl": "/api/data-transfers/12/download",
  "errorDownloadUrl": "/api/data-transfers/12/download?type=errors",
  "appLoginsCreated": 2
}
```
Partial import: valid rows are saved, failed rows are skipped (each row runs in its own savepoint inside one
transaction). `errorDownloadUrl` is null when nothing failed. `appLoginsCreated` only for `employees`.
The error CSV has the module columns, then `line` and `errors`; fix it and upload it again.

### Export request

`POST /api/data-transfers/export/{module}` with an optional JSON body (or query string) of filters.
Only `bonus_calc` has filters: `financialYear` (**required**), `month`, `salesEmployeeId`, `stockistId`
(snake_case `financial_year`, `sales_employee_id`, `stockist_id` also accepted).
File name: `{module}-export-YYYYMMDD-HHMMSS.csv` (IST), for Bonus Calc `bonus-calc-2026-27-m4-export-....csv`.

### History — `GET /api/data-transfers/history?direction=&module=&search=&page=1&per_page=20`

```json
{ "items": [ {
    "id": 12, "direction": "import", "module": "states", "moduleLabel": "State List", "fileName": "states.csv",
    "status": "completed_with_errors", "totalRows": 4, "createdCount": 1, "updatedCount": 1, "failedCount": 2,
    "filters": null, "performedBy": { "id": 1, "name": "Arpit" }, "createdAt": "2026-12-12T11:20:00Z",
    "hasFile": true, "hasErrorFile": true,
    "downloadUrl": "/api/data-transfers/12/download", "errorDownloadUrl": "/api/data-transfers/12/download?type=errors" } ],
  "total": 1, "page": 1, "perPage": 20, "totalPages": 1 }
```
Newest first. `per_page` 1-100 (`perPage` also accepted). `search` matches file name, module, status,
performer name or email. Bad `direction` / `module` → 422.

### Download — `GET /api/data-transfers/{id}/download[?type=errors]`

Streams the stored file exactly as saved. 404 when the transfer, its file or its error file does not exist.

## Modules and CSV columns

| key | label | columns (in order) | required | matched by |
|---|---|---|---|---|
| `states` | State List | name, code | name | code, then name |
| `headquarters` | Headquarter List | state_code, state_name, name, code, address, pincode, phone, email | name + (state_code or state_name) | code, then state + name |
| `employees` | Employee List | employee_code, first_name, last_name, designation, email, phone, states, headquarters, reports_to | employee_code, first_name | employee_code, then email |
| `stockists` | Stockist Entry | code, name, headquarter, assigned_to, address, email, phone, pincode, drug_licence_no, drug_licence_valid_upto, drug_20b_no, drug_20b_valid_upto, drug_21b_no, drug_21b_valid_upto, food_licence_no, food_licence_valid_upto, fssai_no, fssai_valid_upto | code, name | code |
| `product_categories` | Product Types & Product Groups | kind, name | kind, name | kind + name |
| `products` | Products | sku, name, introduced_in, product_type, packaging_unit, product_group, mrp, ptr, pts, scheme, net_rate | sku, name | sku |
| `bonus_calc` | Bonus Calc | financial_year, month, employee_code, stockist_code, sku, sec_qty, extra_qty, closing_stock, *employee_name, stockist_name, product_name, net_rate* (read-only) | employee_code, stockist_code, sku | year + month + employee + stockist + sku |
| `announcement_employees` | Announcements > Employees | name, email, phone, role, location, headquarters, status | name | email, then a unique name |
| `erp_users` | System & Audit > Users | name, email, role, status | name, email | email |

Rules per module (all saves go through the same services as the screens):
- **employees**: `designation` GM/ZSM/DSM/RBM/DBM/ABM/BO. `states`, `headquarters`, `reports_to` take codes (or names / emails)
  separated by `;` (also `|` or `,`). Blank states with headquarters → the headquarters' states. `reports_to` sets the manager
  for that manager's designation. An employee with an email gets an app login (same as Employee List); the one-time password is
  never returned. Passwords are never exported.
- **stockists**: `headquarter` = Headquarter List code or name; `assigned_to` = employee_code or email; dates YYYY-MM-DD (DD-MM-YYYY read too).
- **product_categories**: `kind` = `type` or `group` ("Product Type" / "Product Group" also read).
- **products**: `introduced_in` YYYY-MM; type / group by name. New product → opening rate in Rate History. Existing product: rates
  change only from Rate History, so a different mrp/ptr/pts/scheme/net_rate is a row error.
- **bonus_calc**: employee must be on the Bonus Calc list for that year; stockist assigned to the employee; quantities ≥ 0, 2 decimals.
  Blank `financial_year` / `month` use the upload's `financialYear` / `month`.
- **erp_users**: role Admin, Sales Manager or Sales User only (an Admin can import only Sales Manager / Sales User, as on the Users screen).
  Super Admin and app (Field Staff) accounts cannot be created or changed by CSV. New users get a random password that is never shown —
  set it with Users > Reset password. Export has no password column.

## Storage

Files are saved under `backend/storage/data-transfers/YYYY/MM/<random>.csv` (error files `<random>-errors.csv`), outside
`public/`; `DATA_TRANSFER_STORAGE_PATH` overrides the folder (tests use `storage/test-data-transfers`). Only the relative path is
stored and it is checked against a strict pattern before a download.
