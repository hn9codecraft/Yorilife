-- Enterprise CSV Import & Export: one history table for every import and export run
-- across the 9 data-entry modules (states, headquarters, employees, stockists,
-- product_categories, products, bonus_calc, announcement_employees, erp_users).
-- Files live under backend/storage/data-transfers/ (outside public/); only the
-- relative path is stored here. Times are UTC. Forward-only; the existing
-- imports / import_* tables are not touched.

CREATE TABLE data_transfers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    direction ENUM('import','export') NOT NULL,
    module VARCHAR(64) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(500) NULL,
    error_file_path VARCHAR(500) NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    created_count INT UNSIGNED NOT NULL DEFAULT 0,
    updated_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(32) NOT NULL,
    filters_json JSON NULL,
    performed_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY data_transfers_direction_created_index (direction, created_at),
    KEY data_transfers_module_created_index (module, created_at),
    KEY data_transfers_performed_by_created_index (performed_by, created_at),
    KEY data_transfers_created_index (created_at),
    CONSTRAINT data_transfers_performed_by_foreign FOREIGN KEY (performed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
