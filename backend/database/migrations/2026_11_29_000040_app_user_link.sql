-- Link ERP users to Sales Office employees for the Yorilife Team app.
-- Additive only: new columns, a new role, and a photo path. Existing rows stay as they are.

INSERT INTO roles (slug, name, description) VALUES
    ('field_staff', 'Field Staff', 'Yorilife Team app login for a sales employee. No general ERP screens.');

ALTER TABLE users
    ADD COLUMN sales_employee_id BIGINT UNSIGNED NULL AFTER role_id,
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER status,
    ADD UNIQUE KEY users_sales_employee_id_unique (sales_employee_id),
    ADD CONSTRAINT users_sales_employee_id_foreign
        FOREIGN KEY (sales_employee_id) REFERENCES sales_employees (id) ON DELETE SET NULL;

ALTER TABLE sales_employees
    ADD COLUMN photo_path VARCHAR(255) NULL AFTER email;
