-- Bonus Calc month sheet: the three hand-typed columns Sec. Qty, Extra Qty and
-- Closing Stock. Additive only: three new nullable columns on bonus_calc_lines,
-- no existing column or row is changed. NULL means nothing was typed.
-- Sec. Total Value, Extra Value, Sec. Sales Value and Closing Stock Value are
-- not stored; they are computed from these quantities, PTS and the scheme.

ALTER TABLE bonus_calc_lines
    ADD COLUMN sec_qty DECIMAL(12, 2) NULL AFTER product_sales_qty,
    ADD COLUMN extra_qty DECIMAL(12, 2) NULL AFTER sec_qty,
    ADD COLUMN closing_stock DECIMAL(12, 2) NULL AFTER extra_qty,
    ADD CONSTRAINT bonus_calc_lines_sec_qty_check CHECK (sec_qty IS NULL OR sec_qty >= 0),
    ADD CONSTRAINT bonus_calc_lines_extra_qty_check CHECK (extra_qty IS NULL OR extra_qty >= 0),
    ADD CONSTRAINT bonus_calc_lines_closing_stock_check CHECK (closing_stock IS NULL OR closing_stock >= 0);