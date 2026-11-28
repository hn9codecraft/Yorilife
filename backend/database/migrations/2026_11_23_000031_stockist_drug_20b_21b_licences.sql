-- Stockist form: Drug 20B and Drug 21B licence numbers. Additive only.
ALTER TABLE stockists
    ADD COLUMN drug_licence_20b_no VARCHAR(100) NULL AFTER drug_licence_valid_upto,
    ADD COLUMN drug_licence_21b_no VARCHAR(100) NULL AFTER drug_licence_20b_no;
