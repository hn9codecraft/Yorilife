-- Products > Category: extra category tables the admin adds from the
-- Category page (for example "Therapy" or "Division"). Each table has its
-- own list of items, and every product can pick one item from each table.
-- Additive only. Tables can be renamed but not deleted. Items are soft
-- deleted (the row stays for history) and only while no product uses them.

CREATE TABLE product_category_tables (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY product_category_tables_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_category_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    table_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    deleted_at DATETIME NULL,
    active_name VARCHAR(100) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) STORED,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY product_category_items_active_name_unique (table_id, active_name),
    CONSTRAINT product_category_items_table_id_foreign FOREIGN KEY (table_id) REFERENCES product_category_tables (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_category_values (
    product_id BIGINT UNSIGNED NOT NULL,
    table_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (product_id, table_id),
    KEY product_category_values_item_id_index (item_id),
    CONSTRAINT product_category_values_product_id_foreign FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT product_category_values_table_id_foreign FOREIGN KEY (table_id) REFERENCES product_category_tables (id),
    CONSTRAINT product_category_values_item_id_foreign FOREIGN KEY (item_id) REFERENCES product_category_items (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
