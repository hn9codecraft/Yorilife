-- One pending profile change per sales employee.
-- If two pending rows already exist, the older one is closed so the unique
-- key can be added. The newest pending request is left for the office.
-- Approved and rejected rows are unchanged (the generated column is NULL).

UPDATE app_profile_change_requests older
INNER JOIN app_profile_change_requests newer
    ON newer.sales_employee_id = older.sales_employee_id
   AND newer.status = 'pending'
   AND older.status = 'pending'
   AND older.id < newer.id
SET older.status = 'rejected',
    older.review_comment = COALESCE(older.review_comment, 'Closed because a newer request was already waiting.'),
    older.updated_at = UTC_TIMESTAMP();

ALTER TABLE app_profile_change_requests
    ADD COLUMN pending_employee_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (IF(status = 'pending', sales_employee_id, NULL)) STORED,
    ADD UNIQUE KEY app_profile_change_requests_one_pending (pending_employee_id);
