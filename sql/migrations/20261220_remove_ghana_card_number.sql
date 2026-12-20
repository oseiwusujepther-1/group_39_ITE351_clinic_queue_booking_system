-- Run once against an existing database to permanently remove stored Ghana Card numbers.
ALTER TABLE patients DROP COLUMN ghana_card_number;
