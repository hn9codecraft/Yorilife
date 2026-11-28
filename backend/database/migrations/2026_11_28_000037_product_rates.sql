-- Product rate history (Products > Product > Rate History). Additive only:
-- one new table; no existing table or row is changed.
--
-- Each row is the full set of rates (MRP, PTR, PTS, scheme, net rate) that a
-- product uses from the first day of `effective_from` onward, until a later
-- row starts. Rows are never edited or deleted. A second row for the same
-- product and month (allowed only while that month is current or upcoming)
-- replaces the earlier one; the earlier one stays visible as "Replaced".
-- The rate for a month is the row with the latest effective_from on or
-- before that month, and the highest id among rows of that month.
--
-- Every existing product gets an opening row with its current rates,
-- effective from the start of the earliest financial year in use on
-- Bonus Calc (or of the current financial year when Bonus Calc is empty).
-- Saved bonus_calc_lines keep the rates they were saved with.

CREATE TABLE product_rates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    effective_from DATE NOT NULL,
    mrp DECIMAL(14, 2) NULL,
    ptr DECIMAL(14, 2) NULL,
    pts DECIMAL(14, 2) NULL,
    scheme VARCHAR(50) NULL,
    scheme_buy_qty INT UNSIGNED NULL,
    scheme_free_qty INT UNSIGNED NULL,
    net_rate DECIMAL(14, 2) NULL,
    reason VARCHAR(500) NOT NULL,
    is_opening TINYINT(1) NOT NULL DEFAULT 0,
    changed_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY product_rates_lookup_index (product_id, effective_from, id),
    KEY product_rates_effective_from_index (effective_from),
    KEY product_rates_changed_by_index (changed_by),
    CONSTRAINT product_rates_product_id_foreign FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT product_rates_changed_by_foreign FOREIGN KEY (changed_by) REFERENCES users (id),
    CONSTRAINT product_rates_first_of_month_check CHECK (DAYOFMONTH(effective_from) = 1),
    CONSTRAINT product_rates_mrp_check CHECK (mrp IS NULL OR mrp >= 0),
    CONSTRAINT product_rates_ptr_check CHECK (ptr IS NULL OR ptr >= 0),
    CONSTRAINT product_rates_pts_check CHECK (pts IS NULL OR pts >= 0),
    CONSTRAINT product_rates_net_rate_check CHECK (net_rate IS NULL OR net_rate >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO product_rates
    (product_id, effective_from, mrp, ptr, pts, scheme, scheme_buy_qty, scheme_free_qty, net_rate, reason, is_opening, changed_by, created_at)
SELECT
    p.id,
    COALESCE(
        (SELECT STR_TO_DATE(CONCAT(LEFT(MIN(y.financial_year), 4), '-04-01'), '%Y-%m-%d')
         FROM (
             SELECT financial_year FROM bonus_calc_rows
             UNION ALL
             SELECT financial_year FROM bonus_calc_lines
         ) AS y),
        STR_TO_DATE(CONCAT(IF(MONTH(CURRENT_DATE) >= 4, YEAR(CURRENT_DATE), YEAR(CURRENT_DATE) - 1), '-04-01'), '%Y-%m-%d')
    ),
    p.mrp, p.ptr, p.pts, p.scheme, p.scheme_buy_qty, p.scheme_free_qty, p.net_rate,
    'Opening rate (product rates when rate history started)',
    1,
    NULL,
    CURRENT_TIMESTAMP
FROM products p;