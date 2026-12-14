-- Bills passed on (or settled) outside the hub, before it kept statements: no statement takes them.
ALTER TABLE bills ADD COLUMN handled_outside_note TEXT;
ALTER TABLE bills ADD COLUMN handled_outside_at TIMESTAMPTZ;
