-- Properties with the place-of-use identifiers learned for them, recurring bills with the months
-- they made, bills, statements with their bills; and the tables of the event outbox
-- (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent, and the events the consumer
-- handled (for deduplication). The rules of statements are the database's: a bill is in at most
-- one active (not void) statement, and a property has at most one active statement a month.
CREATE TABLE properties (
    id uuid PRIMARY KEY,
    name TEXT NOT NULL,
    postcode TEXT NOT NULL,
    city TEXT NOT NULL,
    street TEXT NOT NULL,
    number TEXT NOT NULL,
    floor_door TEXT,
    created_at TIMESTAMPTZ NOT NULL,
    archived_at TIMESTAMPTZ
);
CREATE UNIQUE INDEX properties_name ON properties (lower(name));

-- An identifier known for two properties is ambiguous (not used for matching): both rows stay.
CREATE TABLE property_identifiers (
    value TEXT NOT NULL,
    property_id uuid NOT NULL REFERENCES properties (id),
    kind TEXT NOT NULL,
    learned_at TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (value, property_id)
);

CREATE TABLE recurring_bills (
    id uuid PRIMARY KEY,
    property_id uuid NOT NULL REFERENCES properties (id),
    label TEXT NOT NULL,
    type TEXT NOT NULL,
    -- [{"from": "2026-01", "amount": 129400}, …] in order
    amounts JSONB NOT NULL,
    first_month TEXT NOT NULL,
    last_month TEXT,
    currency TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL
);

-- The months a recurring bill made its bill for: made once, even when the bill is deleted later.
CREATE TABLE recurring_months (
    recurring_id uuid NOT NULL REFERENCES recurring_bills (id),
    month TEXT NOT NULL,
    PRIMARY KEY (recurring_id, month)
);

CREATE TABLE bills (
    id uuid PRIMARY KEY,
    origin TEXT NOT NULL,
    state TEXT NOT NULL,
    property_id uuid REFERENCES properties (id),
    provider TEXT,
    type TEXT,
    number TEXT,
    issued_on DATE,
    period_from DATE,
    period_to DATE,
    due_on DATE,
    kind TEXT,
    total BIGINT,
    amount_to_pay BIGINT,
    balance BIGINT,
    currency TEXT NOT NULL,
    -- [{"kind": "PLACE_OF_USE", "value": "…"}, …]
    numbers JSONB NOT NULL,
    place_address TEXT,
    document_file_id TEXT,
    document_path TEXT,
    document_sha256 TEXT,
    document_media_type TEXT,
    reason TEXT,
    parser TEXT,
    label TEXT,
    recurring_id uuid REFERENCES recurring_bills (id),
    recurring_month TEXT,
    -- the names of the fields corrected by hand
    corrected JSONB NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL
);
CREATE UNIQUE INDEX bills_document ON bills (document_sha256);
CREATE UNIQUE INDEX bills_recurring_month ON bills (recurring_id, recurring_month);
CREATE INDEX bills_property ON bills (property_id, period_from);
CREATE INDEX bills_state ON bills (state);

CREATE TABLE statements (
    id uuid PRIMARY KEY,
    property_id uuid NOT NULL REFERENCES properties (id),
    month TEXT NOT NULL,
    status TEXT NOT NULL,
    -- [{"label": "…", "amount": 1000}, …]
    lines JSONB NOT NULL,
    message TEXT,
    created_at TIMESTAMPTZ NOT NULL,
    sent_at TIMESTAMPTZ,
    paid_at TIMESTAMPTZ,
    voided_at TIMESTAMPTZ,
    share_url TEXT,
    share_file_id TEXT,
    share_path TEXT,
    share_expires_at TIMESTAMPTZ
);
CREATE UNIQUE INDEX statements_one_a_month ON statements (property_id, month) WHERE status <> 'VOID';

-- `active` is false once the statement is voided: the bill is free for another statement.
CREATE TABLE statement_bills (
    statement_id uuid NOT NULL REFERENCES statements (id) ON DELETE CASCADE,
    bill_id uuid NOT NULL REFERENCES bills (id),
    charge TEXT NOT NULL,
    position INTEGER NOT NULL,
    active BOOLEAN NOT NULL,
    PRIMARY KEY (statement_id, bill_id)
);
CREATE UNIQUE INDEX statement_bills_one_statement ON statement_bills (bill_id) WHERE active;

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
