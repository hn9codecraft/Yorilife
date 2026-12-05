-- Yorilife Team app: dated history of each product entry (submit, approve, reject).
-- One row per event, so a resubmitted product keeps every earlier submit and reject.
-- actor_role is the role at that moment: employee, manager or super_admin
-- (manager = any non-Super-Admin approver). Times are UTC.
-- Existing entries are backfilled once from the columns they already carry
-- (submitted_*, approved_*, rejected_*, reject_reason). Nothing is dropped or changed.

CREATE TABLE app_entry_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_id BIGINT UNSIGNED NOT NULL,
    event ENUM('submitted','approved','rejected') NOT NULL,
    actor_user_id BIGINT UNSIGNED NULL,
    actor_role VARCHAR(20) NULL,
    note VARCHAR(1000) NULL,
    occurred_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY app_entry_events_entry_index (entry_id, occurred_at, id),
    CONSTRAINT app_entry_events_entry_foreign FOREIGN KEY (entry_id) REFERENCES app_month_entries (id),
    CONSTRAINT app_entry_events_actor_foreign FOREIGN KEY (actor_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill: the current submit of every entry that has one.
INSERT INTO app_entry_events (entry_id, event, actor_user_id, actor_role, note, occurred_at, created_at)
SELECT e.id, 'submitted', e.submitted_by, 'employee', NULL, e.submitted_at, UTC_TIMESTAMP()
FROM app_month_entries e
WHERE e.submitted_at IS NOT NULL;

-- Backfill: the current approval.
INSERT INTO app_entry_events (entry_id, event, actor_user_id, actor_role, note, occurred_at, created_at)
SELECT e.id, 'approved', e.approved_by,
       CASE WHEN r.slug = 'super_admin' THEN 'super_admin' ELSE 'manager' END,
       NULL, e.approved_at, UTC_TIMESTAMP()
FROM app_month_entries e
LEFT JOIN users u ON u.id = e.approved_by
LEFT JOIN roles r ON r.id = u.role_id
WHERE e.approved_at IS NOT NULL;

-- Backfill: the current rejection, with its reason.
INSERT INTO app_entry_events (entry_id, event, actor_user_id, actor_role, note, occurred_at, created_at)
SELECT e.id, 'rejected', e.rejected_by,
       CASE WHEN r.slug = 'super_admin' THEN 'super_admin' ELSE 'manager' END,
       e.reject_reason, e.rejected_at, UTC_TIMESTAMP()
FROM app_month_entries e
LEFT JOIN users u ON u.id = e.rejected_by
LEFT JOIN roles r ON r.id = u.role_id
WHERE e.rejected_at IS NOT NULL;
