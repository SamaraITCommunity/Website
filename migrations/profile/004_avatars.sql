CREATE TABLE profile.avatar (
    id char(32) PRIMARY KEY CHECK (id ~ '^[0-9a-f]{32}$'),
    account_id bigint NOT NULL REFERENCES identity.account (id) ON DELETE CASCADE,
    access_key char(64) NOT NULL,
    storage_key text NOT NULL UNIQUE,
    discard_after timestamptz DEFAULT (clock_timestamp() + interval '24 hours'),
    UNIQUE (account_id, id)
);

CREATE INDEX avatar_discard_after_idx ON profile.avatar (discard_after) WHERE discard_after IS NOT NULL;

ALTER TABLE profile.account_details
    ADD COLUMN avatar_id char(32),
    ADD CONSTRAINT account_details_owned_avatar FOREIGN KEY (account_id, avatar_id) REFERENCES profile.avatar (account_id, id);
