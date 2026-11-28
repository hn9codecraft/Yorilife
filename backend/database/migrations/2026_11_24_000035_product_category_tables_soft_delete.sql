-- Products > Category: an extra category table can now be deleted (only while
-- no product that is not deleted uses one of its items). Soft delete: the
-- table, its columns, items and values stay for history and are hidden.
-- The table name is unique only among tables that are not deleted, so a
-- deleted table's name can be used again.

ALTER TABLE product_category_tables
    ADD COLUMN deleted_at DATETIME NULL AFTER sort_order,
    ADD COLUMN active_name VARCHAR(100) GENERATED ALWAYS AS (IF(deleted_at IS NULL, name, NULL)) STORED AFTER deleted_at;

ALTER TABLE product_category_tables
    ADD UNIQUE KEY product_category_tables_active_name_unique (active_name),
    DROP INDEX product_category_tables_name_unique;
