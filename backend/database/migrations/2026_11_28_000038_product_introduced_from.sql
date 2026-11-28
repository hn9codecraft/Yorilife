-- Product "Introduced in" month (Products > Product). Additive only:
-- one new column on products, no row is deleted.
--
-- A new product is a new product: it exists from the first day of the month it
-- is introduced in, and it is listed and counted in the financial year (April
-- to March) that month belongs to. Bonus Calc offers a product only from its
-- introduction month onward, and its opening rate starts in that month.
--
-- Existing products are filled from their opening rate (the month Rate History
-- started for them), or from the month they were created when there is none.
-- Their saved Bonus Calc lines and rates are not touched.

ALTER TABLE products
    ADD COLUMN introduced_from DATE NULL AFTER scheme_free_qty;

UPDATE products p
SET p.introduced_from = COALESCE(
    (SELECT MIN(r.effective_from) FROM product_rates r WHERE r.product_id = p.id AND r.is_opening = 1),
    DATE_FORMAT(p.created_at, '%Y-%m-01')
);

ALTER TABLE products
    MODIFY COLUMN introduced_from DATE NOT NULL,
    ADD CONSTRAINT products_introduced_first_of_month_check CHECK (DAYOFMONTH(introduced_from) = 1),
    ADD KEY products_introduced_from_index (introduced_from);
