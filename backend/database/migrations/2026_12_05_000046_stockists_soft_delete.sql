-- Soft-delete for stockists: keep the row and its Bonus Calc / sales / app
-- history, and hide it from lists, search, assignments and the mobile app.
-- The code stays unique, so a removed stockist's code cannot be reused.

ALTER TABLE stockists
    ADD COLUMN deleted_at DATETIME NULL AFTER updated_at,
    ADD KEY stockists_deleted_at_index (deleted_at);
