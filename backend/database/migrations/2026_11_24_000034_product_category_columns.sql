-- Products > Category: the extra category tables get their own text columns.
-- The admin names every column of a table (for example "Brand Name",
-- "Company"). Each item stores one text value per column. The first column's
-- value is the item's label (shown in the product form and the product list)
-- and stays cached in product_category_items.name, so the unique name rule and
-- the product snapshots keep working.
-- Additive only. A removed column is soft deleted (the row and its values stay
-- for history and are hidden).
-- Existing tables get one column named like the table, and every existing item
-- gets its current name as the value of that column.

CREATE TABLE product_category_columns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    table_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL,
    active_name VARCHAR(100) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) STORED,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY product_category_columns_active_name_unique (table_id, active_name),
    KEY product_category_columns_table_order_index (table_id, sort_order),
    CONSTRAINT product_category_columns_table_id_foreign FOREIGN KEY (table_id) REFERENCES product_category_tables (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_category_item_values (
    item_id BIGINT UNSIGNED NOT NULL,
    column_id BIGINT UNSIGNED NOT NULL,
    value VARCHAR(100) NOT NULL,
    PRIMARY KEY (item_id, column_id),
    KEY product_category_item_values_column_id_index (column_id),
    CONSTRAINT product_category_item_values_item_id_foreign FOREIGN KEY (item_id) REFERENCES product_category_items (id),
    CONSTRAINT product_category_item_values_column_id_foreign FOREIGN KEY (column_id) REFERENCES product_category_columns (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO product_category_columns (table_id, name, sort_order)
SELECT id, name, 1 FROM product_category_tables;

INSERT INTO product_category_item_values (item_id, column_id, value)
SELECT i.id, c.id, i.name
FROM product_category_items i
JOIN product_category_columns c ON c.table_id = i.table_id;
