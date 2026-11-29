-- Yorilife Team app: month submissions, comments, notifications, push tokens,
-- password-reset requests, profile-change requests, and reminder/escalation log.
-- Times are UTC. Deadline calendar dates are India (Asia/Kolkata) dates.

CREATE TABLE app_month_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    financial_year CHAR(7) NOT NULL,
    month TINYINT UNSIGNED NOT NULL,
    sales_employee_id BIGINT UNSIGNED NOT NULL,
    stockist_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    sec_qty DECIMAL(12,2) NULL,
    closing_stock DECIMAL(12,2) NULL,
    status ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
    submitted_at DATETIME NULL,
    submitted_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    approved_by BIGINT UNSIGNED NULL,
    rejected_at DATETIME NULL,
    rejected_by BIGINT UNSIGNED NULL,
    reject_reason VARCHAR(1000) NULL,
    resubmit_until DATE NULL,
    is_late TINYINT(1) NOT NULL DEFAULT 0,
    is_escalated TINYINT(1) NOT NULL DEFAULT 0,
    escalated_at DATETIME NULL,
    office_edited_at DATETIME NULL,
    office_edited_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY app_month_entries_slot_unique (financial_year, sales_employee_id, month, stockist_id, product_id),
    KEY app_month_entries_status_index (status, financial_year, month),
    KEY app_month_entries_employee_month_index (sales_employee_id, financial_year, month),
    KEY app_month_entries_escalated_index (is_escalated, status),
    CONSTRAINT app_month_entries_employee_foreign FOREIGN KEY (sales_employee_id) REFERENCES sales_employees (id),
    CONSTRAINT app_month_entries_stockist_foreign FOREIGN KEY (stockist_id) REFERENCES stockists (id),
    CONSTRAINT app_month_entries_product_foreign FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT app_month_entries_submitted_by_foreign FOREIGN KEY (submitted_by) REFERENCES users (id),
    CONSTRAINT app_month_entries_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES users (id),
    CONSTRAINT app_month_entries_rejected_by_foreign FOREIGN KEY (rejected_by) REFERENCES users (id),
    CONSTRAINT app_month_entries_office_edited_by_foreign FOREIGN KEY (office_edited_by) REFERENCES users (id),
    CONSTRAINT app_month_entries_month_check CHECK (month BETWEEN 1 AND 12),
    CONSTRAINT app_month_entries_year_check CHECK (REGEXP_LIKE(financial_year, '^[0-9]{4}-[0-9]{2}$')),
    CONSTRAINT app_month_entries_sec_qty_check CHECK (sec_qty IS NULL OR sec_qty >= 0),
    CONSTRAINT app_month_entries_closing_stock_check CHECK (closing_stock IS NULL OR closing_stock >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_entry_comments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_id BIGINT UNSIGNED NOT NULL,
    author_user_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(2000) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY app_entry_comments_entry_index (entry_id, created_at),
    CONSTRAINT app_entry_comments_entry_foreign FOREIGN KEY (entry_id) REFERENCES app_month_entries (id),
    CONSTRAINT app_entry_comments_author_foreign FOREIGN KEY (author_user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    type VARCHAR(80) NOT NULL,
    payload JSON NOT NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY app_notifications_user_index (user_id, read_at, id),
    KEY app_notifications_type_index (type, created_at),
    CONSTRAINT app_notifications_user_foreign FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_push_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token VARCHAR(255) NOT NULL,
    platform ENUM('ios','android','unknown') NOT NULL DEFAULT 'unknown',
    device_name VARCHAR(80) NULL,
    api_token_id BIGINT UNSIGNED NULL,
    last_seen_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY app_push_tokens_token_unique (token),
    KEY app_push_tokens_user_index (user_id, revoked_at),
    CONSTRAINT app_push_tokens_user_foreign FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT app_push_tokens_api_token_foreign FOREIGN KEY (api_token_id) REFERENCES api_tokens (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_password_reset_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    status ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
    requested_ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    completed_by BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY app_password_reset_requests_status_index (status, created_at),
    KEY app_password_reset_requests_email_index (email, created_at),
    CONSTRAINT app_password_reset_requests_user_foreign FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT app_password_reset_requests_completed_by_foreign FOREIGN KEY (completed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_profile_change_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sales_employee_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    fields JSON NOT NULL,
    review_comment VARCHAR(1000) NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY app_profile_change_requests_status_index (status, created_at),
    KEY app_profile_change_requests_employee_index (sales_employee_id, status),
    CONSTRAINT app_profile_change_requests_employee_foreign FOREIGN KEY (sales_employee_id) REFERENCES sales_employees (id),
    CONSTRAINT app_profile_change_requests_user_foreign FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT app_profile_change_requests_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_deadline_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind VARCHAR(50) NOT NULL,
    financial_year CHAR(7) NOT NULL,
    month TINYINT UNSIGNED NOT NULL,
    sales_employee_id BIGINT UNSIGNED NULL,
    entry_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY app_deadline_events_unique (kind, financial_year, month, sales_employee_id, entry_id),
    KEY app_deadline_events_kind_index (kind, created_at),
    CONSTRAINT app_deadline_events_employee_foreign FOREIGN KEY (sales_employee_id) REFERENCES sales_employees (id),
    CONSTRAINT app_deadline_events_entry_foreign FOREIGN KEY (entry_id) REFERENCES app_month_entries (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
