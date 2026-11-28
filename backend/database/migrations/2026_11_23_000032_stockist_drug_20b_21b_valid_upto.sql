-- Stockist form: valid-up-to dates for the Drug 20B and Drug 21B licences. Additive only.
ALTER TABLE stockists
    ADD COLUMN drug_licence_20b_valid_upto DATE NULL AFTER drug_licence_20b_no,
    ADD COLUMN drug_licence_21b_valid_upto DATE NULL AFTER drug_licence_21b_no;
