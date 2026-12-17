CREATE TABLE identity.email_change (
    token_hash char(64) PRIMARY KEY,
    account_id bigint NOT NULL REFERENCES identity.account (id) ON DELETE CASCADE,
    auth_version integer NOT NULL,
    new_email text NOT NULL,
    delivery_token text,
    expires_at timestamptz NOT NULL DEFAULT (clock_timestamp() + interval '30 minutes'),
    consumed_at timestamptz,
    deliver_after timestamptz NOT NULL DEFAULT clock_timestamp()
);

CREATE UNIQUE INDEX one_pending_email_change ON identity.email_change (account_id) WHERE consumed_at IS NULL;
CREATE INDEX email_change_delivery_queue ON identity.email_change (deliver_after) WHERE delivery_token IS NOT NULL;
