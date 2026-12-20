CREATE TABLE volunteer.application (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    task_id varchar(120) NOT NULL REFERENCES volunteer.task (id),
    account_id bigint NOT NULL REFERENCES identity.account (id),
    full_name text NOT NULL CHECK (btrim(full_name) <> ''),
    telegram text NOT NULL CHECK (telegram ~ '^@[a-zA-Z0-9_]{5,32}$'),
    availability text NOT NULL CHECK (btrim(availability) <> ''),
    comment text,
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'withdrawn', 'cancelled')),
    submitted_at timestamptz NOT NULL DEFAULT clock_timestamp(),
    updated_at timestamptz NOT NULL DEFAULT clock_timestamp()
);

CREATE UNIQUE INDEX volunteer_application_live_idx ON volunteer.application (task_id, account_id)
    WHERE status IN ('pending', 'approved', 'rejected');
CREATE INDEX volunteer_application_account_idx ON volunteer.application (account_id, submitted_at DESC, id DESC);
CREATE INDEX volunteer_application_approved_idx ON volunteer.application (task_id) WHERE status = 'approved';
