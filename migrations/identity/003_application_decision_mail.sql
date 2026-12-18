CREATE TABLE identity.application_decision_mail (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    application_type text NOT NULL CHECK (application_type IN ('volunteer', 'speaker')),
    application_id bigint NOT NULL CHECK (application_id > 0),
    account_id bigint NOT NULL REFERENCES identity.account (id) ON DELETE CASCADE,
    application_title text NOT NULL,
    decision text NOT NULL CHECK (decision IN ('approved', 'rejected')),
    deliver_after timestamptz NOT NULL DEFAULT now(),
    sent_at timestamptz,
    UNIQUE (application_type, application_id)
);

CREATE INDEX application_decision_mail_queue_idx ON identity.application_decision_mail (deliver_after, id)
    WHERE sent_at IS NULL;
