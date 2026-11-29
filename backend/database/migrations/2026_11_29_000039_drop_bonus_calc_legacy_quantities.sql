-- Drop the Bonus Calc quantity columns that the month sheet no longer shows:
-- opening_qty, new_purchase_qty, product_sales_qty and bonus_amount, with
-- their CHECK constraints. Sheet quantities (sec_qty, extra_qty, closing_stock)
-- and every other table or column are left unchanged.

ALTER TABLE bonus_calc_lines
    DROP CHECK bonus_calc_lines_opening_qty_check,
    DROP CHECK bonus_calc_lines_new_purchase_qty_check,
    DROP CHECK bonus_calc_lines_product_sales_qty_check,
    DROP CHECK bonus_calc_lines_bonus_amount_check,
    DROP COLUMN opening_qty,
    DROP COLUMN new_purchase_qty,
    DROP COLUMN product_sales_qty,
    DROP COLUMN bonus_amount;
