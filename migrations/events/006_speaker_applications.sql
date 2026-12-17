ALTER TABLE events.event
    ADD COLUMN speaker_call_open boolean NOT NULL DEFAULT false,
    ADD COLUMN speaker_call_deadline timestamptz CHECK (isfinite(speaker_call_deadline)),
    ADD CONSTRAINT event_speaker_call_organizer CHECK (NOT speaker_call_open OR organizer = 'sitc');

CREATE TABLE events.speaker_application (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    account_id bigint NOT NULL REFERENCES identity.account (id),
    target_event_id bigint REFERENCES events.event (id),
    assigned_event_id bigint REFERENCES events.event (id) ON DELETE SET NULL,
    full_name text NOT NULL CHECK (btrim(full_name) <> ''),
    city text NOT NULL CHECK (btrim(city) <> ''),
    phone text NOT NULL CHECK (phone ~ '^\+[1-9][0-9]{6,14}$'),
    email text NOT NULL CHECK (btrim(email) <> ''),
    telegram text CHECK (telegram ~ '^@[a-zA-Z0-9_]{5,32}$'),
    title text NOT NULL CHECK (btrim(title) <> ''),
    description text NOT NULL CHECK (btrim(description) <> ''),
    bio text,
    company text,
    position text,
    photo_url text CHECK (photo_url ~ '^https://[^[:space:]]+$'),
    status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled')),
    submitted_at timestamptz NOT NULL DEFAULT statement_timestamp(),
    updated_at timestamptz NOT NULL DEFAULT statement_timestamp(),
    CHECK (target_event_id IS NULL OR assigned_event_id IS NULL)
);

CREATE INDEX speaker_application_account_idx ON events.speaker_application (account_id, submitted_at DESC, id DESC);
CREATE INDEX speaker_application_target_idx ON events.speaker_application (target_event_id);
CREATE INDEX speaker_application_assigned_idx ON events.speaker_application (assigned_event_id);
