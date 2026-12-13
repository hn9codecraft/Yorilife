-- Financial years 2025-2026 through 2039-2040 (15 years), as requested for go-live.
-- Forward-only. Existing rows keep their ids; INSERT IGNORE skips labels that already exist.
-- 2024-2025 is removed only when nothing references it (master_sheet_entries / master_sheet_changes).

INSERT IGNORE INTO financial_years (label, starts_on, ends_on, created_by) VALUES
    ('2025-2026', '2025-04-01', '2026-03-31', NULL),
    ('2026-2027', '2026-04-01', '2027-03-31', NULL),
    ('2027-2028', '2027-04-01', '2028-03-31', NULL),
    ('2028-2029', '2028-04-01', '2029-03-31', NULL),
    ('2029-2030', '2029-04-01', '2030-03-31', NULL),
    ('2030-2031', '2030-04-01', '2031-03-31', NULL),
    ('2031-2032', '2031-04-01', '2032-03-31', NULL),
    ('2032-2033', '2032-04-01', '2033-03-31', NULL),
    ('2033-2034', '2033-04-01', '2034-03-31', NULL),
    ('2034-2035', '2034-04-01', '2035-03-31', NULL),
    ('2035-2036', '2035-04-01', '2036-03-31', NULL),
    ('2036-2037', '2036-04-01', '2037-03-31', NULL),
    ('2037-2038', '2037-04-01', '2038-03-31', NULL),
    ('2038-2039', '2038-04-01', '2039-03-31', NULL),
    ('2039-2040', '2039-04-01', '2040-03-31', NULL);

DELETE FROM financial_years
WHERE label = '2024-2025'
  AND NOT EXISTS (SELECT 1 FROM master_sheet_entries e WHERE e.year_id = financial_years.id)
  AND NOT EXISTS (SELECT 1 FROM master_sheet_changes c WHERE c.year_id = financial_years.id);
