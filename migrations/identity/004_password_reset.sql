ALTER TABLE identity.account ADD COLUMN auth_version integer NOT NULL DEFAULT 0;

CREATE TABLE identity.password_reset (
    token_hash char(64) PRIMARY KEY,
    account_id bigint NOT NULL REFERENCES identity.account (id) ON DELETE CASCADE,
    email text NOT NULL,
    delivery_token text,
    expires_at timestamptz NOT NULL DEFAULT (clock_timestamp() + interval '30 minutes'),
    consumed_at timestamptz,
    deliver_after timestamptz NOT NULL DEFAULT clock_timestamp()
);

CREATE UNIQUE INDEX one_pending_password_reset ON identity.password_reset (account_id) WHERE consumed_at IS NULL;
CREATE INDEX password_reset_delivery_queue ON identity.password_reset (deliver_after) WHERE delivery_token IS NOT NULL;
