-- The owner's own bills (bills-own-costs-plan.md): a bill kept personal has no property and is
-- never in a statement; the numbers learned from personal bills (customer, contract, payer) find
-- their later bills; a recurring bill can be the owner's own (no property) and come every month,
-- every three months or once a year.
ALTER TABLE bills ADD COLUMN personal BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE bills ADD CONSTRAINT bills_personal_has_no_property CHECK (NOT personal OR property_id IS NULL);
CREATE INDEX bills_personal ON bills (period_from) WHERE personal;

CREATE TABLE personal_identifiers (
    value TEXT PRIMARY KEY,
    kind TEXT NOT NULL,
    learned_at TIMESTAMPTZ NOT NULL
);

ALTER TABLE recurring_bills ALTER COLUMN property_id DROP NOT NULL;
ALTER TABLE recurring_bills ADD COLUMN frequency TEXT NOT NULL DEFAULT 'MONTHLY';
