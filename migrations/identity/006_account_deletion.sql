ALTER TABLE identity.account ADD COLUMN deleted_at timestamptz;

ALTER TABLE identity.account ADD CONSTRAINT deleted_account_is_inactive CHECK (deleted_at IS NULL OR NOT is_active);
