ALTER TABLE identity.account
    ALTER COLUMN display_name DROP NOT NULL,
    ADD COLUMN email_verified_at timestamptz,
    ADD COLUMN registration_return_to text;

UPDATE identity.account SET email_verified_at = created_at;

CREATE TABLE identity.email_verification (
    token_hash char(64) PRIMARY KEY,
    account_id bigint NOT NULL REFERENCES identity.account(id) ON DELETE CASCADE,
    delivery_token text,
    expires_at timestamptz NOT NULL DEFAULT (now() + interval '24 hours'),
    consumed_at timestamptz,
    deliver_after timestamptz NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX one_pending_email_verification
    ON identity.email_verification (account_id) WHERE consumed_at IS NULL;
CREATE INDEX verification_delivery_queue
    ON identity.email_verification (deliver_after) WHERE delivery_token IS NOT NULL;
