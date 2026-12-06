# Yorilife ERP — Proposed Data Model

> **Status (2 Dec 2026):** authentication tables (Sprint 3), the business tables (Sprint 4 onward), product rates, Bonus Calc, the Sales Office employee list, imports and the Yorilife Team app tables are all **implemented** by `backend/database/migrations/` (42 files, latest `2026_11_29_000042`). Sections below marked "Update 2 Dec 2026" were added to match the code.
> The web app loads and saves the same record shapes through `/api/erp` and the resource endpoints. Ids are strings in JSON.
> Open questions that are still not built are listed in [SPRINT_PLAN.md](SPRINT_PLAN.md).

## Implemented (Sprint 3): authentication

These tables **exist** and are created by migrations in `backend/database/migrations/` (`php bin/migrate.php`). All `DATETIME` values are UTC.

### `roles`
| Column | Type | Notes |
| ------ | ---- | ----- |
| id | SMALLINT UNSIGNED PK | |
| slug | VARCHAR(50) UNIQUE | `super_admin`, `admin`, `sales_manager`, `sales_user` (seeded by the migration; proposed names pending approval) |
| name, description | VARCHAR | Display text |
| created_at, updated_at | DATETIME | |

Permissions per role are in `backend/config/permissions.php` (keyed by slug), not in a table, until module permissions are approved.

### `users`
| Column | Type | Notes |
| ------ | ---- | ----- |
| id | BIGINT UNSIGNED PK | |
| name | VARCHAR(150) | |
| email | VARCHAR(254) UNIQUE | Sign-in identity, stored trimmed + lower-case |
| password_hash | VARCHAR(255) | bcrypt (cost 12). Never returned by the API |
| role_id | FK → roles | One role per user |
| status | ENUM('active','disabled','locked') | Disabled or locked users can't sign in. Locking an account, and resetting a password, also revokes that user's sessions and device tokens |
| auth_epoch | INT UNSIGNED | Increased when sessions must end. A session from an older epoch is rejected |
| last_login_at | DATETIME NULL | |
| created_at, updated_at | DATETIME | |

### `login_attempts`
`identifier_hash` CHAR(64) (SHA-256 of the email typed), `ip_address`, `succeeded`, `attempted_at`, `archived_at`. It is used only to throttle failed sign-ins. Old rows are archived by the retention setting. They are not deleted.

### Authenticator, device tokens and privacy

`user_totp` stores one authenticator secret per user (`enabled_at` is set only after a valid code). `user_recovery_codes` stores SHA-256 hashes of one-time recovery codes. `api_tokens` stores the SHA-256 hash, a short prefix, name, expiry, last use and revocation time of a personal device token. The plaintext token is returned only when it is created. `user_sessions` records the server session id so a password reset or a lock can remove that user's session files. `privacy_consents` and `privacy_requests` record consent and export, correction and anonymise requests. Anonymising masks personal fields on the existing row. It does not delete the row. `audit_chain_head` stores the latest audit hash separately so deleting the newest audit rows is detected.

### `schema_migrations`
`version`, `applied_at`. Maintained by `bin/migrate.php`.

Sessions are stored by PHP in `backend/storage/sessions`, not in the database.

---

## Implemented (Sprint 4): business modules

Differences from the earlier proposal, matching the approved Sprint 4 rules:

- Optional codes on headquarters, managers and stockists are unique when set. Empty codes are stored as NULL. Names are not unique.
- Stockists have `headquarters_id` only. There is no manager foreign key.
- Catalogue names are unique per `kind`, including soft-deleted rows. A term used by an active product cannot be soft-deleted. Deleted products may still point at a later soft-deleted term, so restore keeps the link.
- Product `code` is unique among active products only (`active_code`). Restoring a product whose code is now used by another active product is refused.
- Financial years live in `financial_years` (`label`, `starts_on`, `ends_on`, `created_by`). Seeded years 2024-2025, 2025-2026 and 2026-2027 have `created_by` NULL. A year created in the app starts with no sheet rows. April–March only.
- The current scheme lives on `products`. A value such as `10+5` also sets `scheme_buy_qty` and `scheme_free_qty`. Other text leaves those quantities NULL. Strip pack, MRP, PTR and PTS live on `master_sheet_entries`, one set per financial year. Included / Excluded is that year’s Extra Bonus / Incentive eligibility, and may be unset. Older year-wise `scheme` columns are kept and are not written by the application.
- `sales_entries` has one row per stockist per month. Amounts are `DECIMAL(14,2)`, not negative. `final_value` is stored as entered and is never calculated. There is no product column and no delete API.

## Reference shapes

Conventions: MySQL 8, InnoDB, `utf8mb4`. Every table has `id BIGINT UNSIGNED PK`, `created_at` and `updated_at`. Soft-deletable tables add `deleted_at DATETIME NULL`, and rows are never physically deleted. `*_by` columns reference `users.id`.

## Sales Office hierarchy

```
managers (level 3)                 no parent; top of the hierarchy
     └──* managers (level 2)          parent = 3rd line manager
              └──* managers (level 1) parent = 2nd line manager
                       └──* headquarters   parent = 1st line manager
                                └──* stockists
```

### `headquarters`
| Column | Type | Notes |
| ------ | ---- | ----- |
| name | VARCHAR(150) NOT NULL | Names are not unique |
| state | VARCHAR(100) NOT NULL on write | Added in Sprint 5. Nullable only for rows created before that migration |
| address | VARCHAR(255) NOT NULL on write | Headquarters address |
| pincode | CHAR(6) NOT NULL on write | Six digits |
| phone | VARCHAR(20) NOT NULL on write | Stored as entered, including a country code or leading zero. Demo numbers are fictional |
| email | VARCHAR(254) NULL | Required when the request sends `locationId` |
| location_id | FK → locations NULL | The Location state. Filled from the location headquarters, `locationId`, or a matching state name |
| location_headquarters_id | FK → location_headquarters NULL | The location-headquarters name this office uses. Deleting that name clears the link and leaves the office |
| code | VARCHAR(50) NULL | Unique when set; stored as text so `HQ-001` keeps its zeros |
| parent_manager_id | FK → managers NULL | The 1st line manager this headquarters belongs to. Required on create and update |

### `managers`
One table for all three levels. The parent is either a headquarters or another manager.

| Column | Type | Notes |
| ------ | ---- | ----- |
| level | TINYINT NOT NULL | 1, 2 or 3 |
| name | VARCHAR(150) NOT NULL | |
| code | VARCHAR(50) NULL | Employee code |
| parent_headquarters_id | FK → headquarters NULL | Set when the parent is a headquarters |
| parent_manager_id | FK → managers NULL | Set when the parent is a manager |

Rules (enforced in the API, plus a CHECK where MySQL allows):
- level 3 → no parent;
- level 2 → parent is a level-3 manager;
- level 1 → parent is a level-2 manager;
- `parent_headquarters_id` stays in the table and is null for every current row. A level cannot be skipped.
- `locations` holds the states managed on the Location page (`id`, `name`, `code`). The first six rows are Gujarat `GUJ`, Andhra Pradesh `AP`, Arunachal Pradesh `ARP`, Assam `ASM`, Bihar `BIH` and Chhattisgarh `CG`. Names and codes are unique without regard to case. Codes are stored in uppercase.
- `headquarters.location_id` points at one of those states. `headquarters.state` keeps the state name. `headquarters.email` is the office email. A new code uses `HQ-` plus digits (`HQ-001`). Older codes are left unchanged. The headquarters still belongs to one 1st line manager, and stockists still belong to a headquarters.
- `manager_states` links a manager to those rows (`manager_id`, `location_id`). A 3rd line manager can have several. A 2nd line manager chooses one or more of the states already assigned to their 3rd line manager. A 1st line manager chooses one or more of the states already assigned to their 2nd line manager, and can store an optional email and phone. Renaming a location updates the name everywhere it is assigned. A location that is still assigned cannot be deleted.
- `managers.email` and `managers.phone` are optional. The 3rd line manager form may leave both empty. A provided email must be valid and unique. Phone is stored as text, including a leading zero or country code. A manager who still has child managers or headquarters cannot be deleted.
- Location headquarters names live in `location_headquarters` and store the state, name, code, address, pincode, phone, and email. The phone is stored as entered and can include a country code. `POST /api/location-headquarters` adds that record and does not create an office. A new code is `HQ-` plus digits. Existing codes are not rewritten.
- The Headquarters form sends `locationHeadquartersId` and the 1st line manager. The office copies the name, state, code, and contact details from that location headquarters and does not create another one. A second office cannot use the same location headquarters. A request that omits `locationHeadquartersId` and sends `locationId` still stores that location. A request that omits both still checks `state` against `backend/config/states.php`. Older codes are not rewritten. Deleting a headquarters office also removes the stockists and sales entries recorded for it, and clears any manager link that still points at that office. The location headquarters record stays and can be deleted from the Location page once no office uses it. A location that is still assigned to a manager or a headquarters cannot be deleted.

A manager's headquarters is derived by walking up the chain and is not stored, so it can't drift.

### `stockists`
| Column | Type | Notes |
| ------ | ---- | ----- |
| name | VARCHAR(150) NOT NULL | |
| code | VARCHAR(50) NULL | Unique when set. A new code is `ST-` plus digits (`ST-001`). Older codes are left unchanged |
| address | VARCHAR(255) NULL | Optional |
| pincode | VARCHAR(6) NULL | Optional. Six digits when provided |
| phone | VARCHAR(20) NULL | Optional. Stored as entered, including a country code |
| email | VARCHAR(255) NULL | Optional |
| headquarters_id | FK → headquarters NOT NULL | Direct HQ mapping (required). The stockist's state is the headquarters state |

A stockist's hierarchy view shows the managers under its headquarters. Deleting a stockist also removes the sales entries recorded for it. Whether a stockist should also be assigned to a specific manager is still to be confirmed; it would be a nullable `manager_id`.

## Products

### `catalogue_terms`
Group categories and product categories share this table. A product category’s `parent_id` is its group category. Tags and badges remain in the table from earlier sprints; they are not a product-menu module.

| Column | Type | Notes |
| ------ | ---- | ----- |
| kind | ENUM('group_category','category','tag','badge') NOT NULL | |
| parent_id | FK → catalogue_terms NULL | Set for a product category. A group category has no parent. Existing unmapped categories stay NULL until an admin chooses a group |
| name | VARCHAR(100) NOT NULL | |
| deleted_at | DATETIME NULL | Soft delete: hidden from pickers, kept for history |

A group category cannot be deleted while an active product category belongs to it. A product category cannot be deleted while an active product uses it.

### `products`
| Column | Type | Notes |
| ------ | ---- | ----- |
| name | VARCHAR(200) NOT NULL | |
| code | VARCHAR(50) NULL | |
| category_id | FK → catalogue_terms NOT NULL on write | kind = category, and that category’s parent is the chosen group |
| scheme | VARCHAR(50) NULL | Current product scheme, stored as entered |
| scheme_buy_qty, scheme_free_qty | INT UNSIGNED NULL | Set when the scheme is `buy+free`, such as `10+5` |
| deleted_at | DATETIME NULL | Soft delete: leaves the Product List and appears under Deleted Products |

### `product_terms` (pivot)
`product_id` FK, `term_id` FK (kind tag or badge), primary key (`product_id`, `term_id`).

### Products rebuild (update 2 Dec 2026)

The Products menu is now Category, Product and Rate Changes. Older tables stay in the database.

- `product_types` and `product_groups` (migration `000029`): names are unique among records that are not deleted (`active_name`); soft delete keeps the row.
- `product_category_tables`, `product_category_columns`, `product_category_items` and `product_category_item_values` (`000033`–`000035`): extra category tables the admin adds (for example "Therapy"). Each table has named text columns and items; the first column's value is the item's label, cached in `product_category_items.name`. Tables, columns and items are soft-deleted, and an item or table cannot be deleted while a product that is not deleted uses it.
- `products.introduced_from` (`000038`, DATE NOT NULL, always the 1st of a month): the month a product exists from. Bonus Calc offers a product only from that month, and its opening rate starts there.

### `product_rates`
Added 28 Nov 2026 (`000037`). Rows are never edited or deleted. Each row is the full set of rates a product uses from the first day of `effective_from` until a later row starts.

| Column | Type | Notes |
| ------ | ---- | ----- |
| product_id | FK → products NOT NULL | |
| effective_from | DATE NOT NULL | Always the 1st of a month (CHECK) |
| mrp, ptr, pts, net_rate | DECIMAL(14,2) NULL | Not negative |
| scheme, scheme_buy_qty, scheme_free_qty | VARCHAR(50) / INT UNSIGNED NULL | Same meaning as on `products` |
| reason | VARCHAR(500) NOT NULL | 5–500 characters, required from the app |
| is_opening | TINYINT(1) | 1 for the row created by the migration (or when a product is introduced) |
| changed_by | FK → users NULL | Only a Super Admin can add a rate (`products.rates.manage`) |

The rate for a month is the row with the latest `effective_from` on or before that month, and the highest `id` among rows of that month. A second row for the same product and month (allowed only while that month is current or upcoming) replaces the earlier one, which stays visible as "Replaced". A rate cannot start in a completed month. Saved `bonus_calc_lines` keep the rates they were saved with.

### `product_changes`
Append-only audit trail for products.

| Column | Type | Notes |
| ------ | ---- | ----- |
| product_id | FK → products | |
| action | ENUM('created','updated','deleted') | |
| changes | JSON | `[{ field, from, to }]`, stored as readable values at the time of change |
| changed_by | FK → users NULL | |
| changed_at | DATETIME | |

## Master Product Sheet

### `financial_years`
`label` VARCHAR(9) UNIQUE (e.g. `2025-2026`), April–March `starts_on` / `ends_on`.

### `master_sheet_entries`
One row per product per financial year. Editing one year does not change another.

| Column | Type | Notes |
| ------ | ---- | ----- |
| year_id | FK → financial_years | |
| product_id | FK → products | Deleted products keep their past entries |
| inclusion | ENUM('included','excluded') NULL | NULL means Not set. Eligibility for that year’s Extra Bonus / Incentive Scheme |
| strip_pack | VARCHAR(50) NULL | Year-specific |
| mrp, ptr, pts | DECIMAL(14,2) NULL | Year-specific, not negative |
| scheme, scheme_buy_qty, scheme_free_qty | kept, not written | Previous year-wise values. The current scheme is on `products` |
| UNIQUE | (year_id, product_id) | |

### `master_sheet_changes`
Inclusion changes for a year. Scheme changes are stored once in `product_changes`. Older scheme rows in this table are still shown with product history, without a second copy.

| Column | Type |
| ------ | ---- |
| year_id, product_id | FKs |
| field | VARCHAR(50) |
| old_value, new_value | VARCHAR(255) NULL |
| changed_by | FK → users NULL |
| changed_at | DATETIME |

## Sales

> **Update 2 Dec 2026:** Sales Entry was removed from the menu after PR #14. The `sales_entries` rows were backed up and cleared, and no API reads or writes the table now. The empty table is kept. Dropping it ("Phase B") needs the owner's approval. `sales_entries.location_headquarters_id` (migration `000028`) points at the State / Headquarter List.

### `sales_entries`
| Column | Type | Notes |
| ------ | ---- | ----- |
| sales_month | DATE NOT NULL | First day of the month |
| headquarters_id | FK → headquarters NOT NULL | Stored as at the time of sale, so history survives stockist re-mapping |
| stockist_id | FK → stockists NOT NULL | |
| achievement_value | DECIMAL(14,2) NULL | |
| bonus | DECIMAL(14,2) NULL | "Point 4" field. Meaning to confirm |
| deduction | DECIMAL(14,2) NULL | Same as "Deduction Value"? To confirm |
| final_value | DECIMAL(14,2) NULL | **Entered, not calculated** until the formula is approved |
| entered_by | FK → users NULL | Administrator-only entry once roles exist |

Whether there can be more than one entry per stockist per month (a unique key on `stockist_id` + `sales_month`) is still to be confirmed.

## Sales Office employees (update 2 Dec 2026)

`sales_employees` (migrations `000025`, `000026`, `000040`) is the live employee model. The older `managers` and `manager_states` tables, `/api/managers` and the Hierarchy page still exist and must not be removed without approval.

| Column | Type | Notes |
| ------ | ---- | ----- |
| name, first_name, last_name | VARCHAR | `name` keeps the full name. Every employee field is optional |
| employee_code, phone, email | VARCHAR | Unique among active (not deleted) rows through generated `active_*` columns. Email is stored lower-case |
| designation | VARCHAR(10) NULL | `GM`, `ZSM`, `DSM`, `RBM`, `DBM`, `ABM`, `BO` (highest to lowest) |
| photo_path | VARCHAR NULL | File name under `backend/storage/app-photos/` |
| deleted_at | DATETIME NULL | Soft delete. Stockists are unassigned and manager links cleared |

`sales_employee_states` and `sales_employee_headquarters` hold the many states and headquarters of one employee. The older `location_id` and `location_headquarters_id` columns stay but are no longer written.

Stockists (migration `000027`, `000031`, `000032`) gained `assigned_employee_id` (one assignee, no dates), `location_headquarters_id`, and licence numbers with valid-up-to dates: Drug, Food, FSSAI, and 20B and 21B (each with a number and a date). The older Drug Licence "valid up to" date still exists; whether to keep it is undecided. `stockists.headquarters_id` is optional now.

## Bonus Calc

Separate from `sales_entries`. A financial year is stored as `2026-27` (April–March). Calendar months are 1–12.

### `bonus_calc_rows`
Who is on the Bonus Calc list for one financial year. `deleted_at` removes them from that list only; the Sales Office employee stays. The same employee cannot be active twice in one year (`active_employee_year`).

| Column | Type | Notes |
| ------ | ---- | ----- |
| financial_year | CHAR(7) | e.g. `2026-27` |
| sales_employee_id | FK → sales_employees | |
| deleted_at | DATETIME NULL | Soft delete |

### `bonus_calc_lines`
One saved product row for a financial year, employee, month, stockist and product. MRP, PTR, PTS, scheme, packaging and net rate are copied from the product the first time the line is saved and are not rewritten. Sec. Qty, Extra Qty and Closing Stock are optional (NULL when nothing was typed). Sec. Total Value, Extra Value, Sec. Sales Value and Closing Stock Value are computed and are not stored. The formulas are: Sec. Total Value = (Sec. Qty ÷ scheme total) × scheme first number × PTS; Extra Value = Extra Qty × PTS; Closing Stock Value = Closing Stock × PTS; Sec. Sales Value = Sec. Total Value − Extra Value (a blank Extra counts as 0, so the result can be negative). The columns `opening_qty`, `new_purchase_qty`, `product_sales_qty` and `bonus_amount` were dropped on 29 Nov 2026 (migration `000039`) after a backup.

No entry lock (removed 6 Dec 2026): quantities on any month can be added or changed at any time, by the ERP sheet or by an app submit / Super Admin edit. Rates on a saved line stay as saved; a month before the current month cannot take a new rate.

| Column | Type | Notes |
| ------ | ---- | ----- |
| month | TINYINT | 1–12 |
| sec_qty, extra_qty, closing_stock | DECIMAL(12,2), nullable | Optional typed month quantities; NULL means blank |
| net_rate | DECIMAL(12,2) NULL | Snapshot copied onto the line at first save |

## Imports

### `import_batches`
`import_type`, `original_filename`, `stored_path`, `status` ENUM('pending','processing','completed','failed'), `total_rows`, `successful_rows`, `failed_rows`, `imported_by`, `started_at`, `finished_at`.

### `import_errors`
`batch_id` FK, `line_number`, `column_name`, `message`.

## Yorilife Team app (YE-24 Phase 0)

Added 29 Nov 2026. Times in these tables are UTC. Calendar dates computed in `AppClock` (the optional submit deadline) are India dates.

- `users.sales_employee_id` (unique, nullable) links an ERP user to a Sales Office employee. `users.must_change_password` is set when a one-time password is issued.
- New role `field_staff`: app login for a sales employee. Permissions: `app.approve` only (the slug is kept; it now means "view the team's Pending / Submitted status"). Admin and Super Admin also have `app.admin`.
- `sales_employees.photo_path` stores a file name under `backend/storage/app-photos/` (employee-uploaded photo, no approval).
- The app's open month is always the previous calendar month. There is no approval step, no submit or approve window, no day-11 escalation and no 15th lock in the app: the employee may submit and re-submit at any time. One switch in `backend/config/app_entries.php` (`submit_deadline_enabled`, default `false`; `submit_deadline_day`, default 3) can turn on a submit deadline on that day of the following month; when off there is no deadline and nothing locks. The ERP Bonus Calc sheet has no entry lock either: the day-15 cutoff (`MonthClock::ENTRY_CUTOFF_DAY`, `isEntryLocked`, `entryDeadline`) was removed on 6 Dec 2026, so `bonus_calc_lines` can be saved for any month at any time. Only the rate lock (`MonthClock::isRateLocked`: a month before the current month keeps its rates) remains.
- `app_month_entries`: one row per employee + month + stockist + product (same grain as `bonus_calc_lines`). Holds only Sec. Qty and Closing Stock. New code writes only `draft` and `submitted`. Submit (both values required) writes Sec. Qty and Closing Stock straight to `bonus_calc_lines` (Extra Qty untouched); a re-submit updates both; a draft is never written to Bonus Calc. The enum still allows `approved` / `rejected` for old rows, which are mapped in code, never migrated: `approved` = Submitted; `rejected` = Submitted when both figures are present, otherwise Pending. Managers and Super Admin see Pending (no row or draft) or Submitted. `approved_*`, `rejected_*`, `reject_reason`, `resubmit_until`, `is_late`, `is_escalated`, `escalated_at` are legacy columns (no longer set; a submit clears `rejected_*`, `reject_reason`, `resubmit_until`). Office Bonus Calc edits and Super Admin app edits are recorded on `office_edited_at` / `office_edited_by`.
- `app_entry_comments`: comments on a submission (manager or employee). The table and its rows are kept, but the API no longer reads or writes them. There is no comment endpoint and no `comments` field on product or detail payloads.
- `app_notifications`: in-app inbox (`type` is a code, `payload` is JSON).
- `app_push_tokens`: Expo push token registration. Sending is stubbed in `PushNotificationService`.
- `app_password_reset_requests`: forgot-password requests for the office / Super Admin to complete (no SMS/email provider yet).
- `app_profile_change_requests`: pending employee profile field changes, applied only after ERP approval.
- `app_deadline_events`: idempotency log for reminders and escalations. Retired, superseded by the 6 Dec 2026 no-approval change: now only a legacy log of the old reminders and escalations (no longer written). `app_entry_events` (submitted / approved / rejected history) is also no longer written or read; old rows stay.
- `app_notifications.type`: new type `entry_edited_by_admin` (payload `entryId`, `salesEmployeeId`, `employeeName`, `stockistId`, `stockistName`, `productId`, `productName`, `financialYear`, `month`, `monthLabel`, `old { secQty, closingStock }`, `new { secQty, closingStock }`). The types `entry_submitted`, `entry_approved`, `entry_rejected`, `entry_comment`, `reminder_day3`, `reminder_day5`, `missed_submit`, `entry_escalated`, `entry_escalated_manager`, `month_locked` are no longer created; old rows stay readable. No schema change was needed.
- `app_one_time_secrets` (`000042`): the encrypted one-time password of a mobile login, one row per user (`user_id` PK, `ciphertext`). It is shown to a Super Admin only while `must_change_password` is set, and each reveal is audited. The key is in `backend/storage/app-otp.key` (git-ignored, not in `.env`). The ciphertext and the key must never appear in docs, logs or commits.

On leaving, the employee row is still only soft-deleted. The linked user is disabled, sessions plus API and push tokens are revoked, and the login email is retired to a unique left.{userId}.{employeeId}@yorilife.invalid address so a later employee can reuse the same work email. Rows in the app tables and the user row are kept.

The `field_staff` role is not assignable from the Users screen; logins are created only when a sales employee is added or provisioned (or when their email is added later).
