CREATE TABLE profile.account_details (
    account_id bigint PRIMARY KEY REFERENCES identity.account(id) ON DELETE CASCADE,
    fields jsonb NOT NULL DEFAULT '{}'::jsonb
);
