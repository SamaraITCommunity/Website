CREATE TABLE events.schedule_item (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    event_id bigint NOT NULL REFERENCES events.event (id) ON DELETE CASCADE,
    starts_at timestamptz NOT NULL,
    ends_at timestamptz,
    title text NOT NULL CHECK (btrim(title) <> ''),
    description text,
    track text,
    room text,
    UNIQUE (event_id, id),
    CHECK (isfinite(starts_at) AND (ends_at IS NULL OR (isfinite(ends_at) AND ends_at > starts_at)))
);

CREATE INDEX schedule_item_event_start_idx ON events.schedule_item (event_id, starts_at, id);

CREATE TABLE events.speaker (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    event_id bigint NOT NULL REFERENCES events.event (id) ON DELETE CASCADE,
    name text NOT NULL CHECK (btrim(name) <> ''),
    role text,
    company text,
    photo_url text CHECK (photo_url ~ '^https://[^[:space:]]+$'),
    photo_alt text,
    bio text,
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    UNIQUE (event_id, id),
    CHECK ((photo_url IS NULL) = (photo_alt IS NULL))
);

CREATE TABLE events.schedule_speaker (
    event_id bigint NOT NULL,
    schedule_item_id bigint NOT NULL,
    speaker_id bigint NOT NULL,
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    PRIMARY KEY (schedule_item_id, speaker_id),
    FOREIGN KEY (event_id, schedule_item_id) REFERENCES events.schedule_item (event_id, id) ON DELETE CASCADE,
    FOREIGN KEY (event_id, speaker_id) REFERENCES events.speaker (event_id, id) ON DELETE CASCADE
);

CREATE INDEX schedule_speaker_by_speaker_idx ON events.schedule_speaker (event_id, speaker_id);

CREATE TABLE events.speaker_link (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    speaker_id bigint NOT NULL REFERENCES events.speaker (id) ON DELETE CASCADE,
    label text NOT NULL CHECK (btrim(label) <> ''),
    path text CHECK (left(path, 1) = '/' AND left(path, 2) <> '//' AND strpos(path, chr(92)) = 0 AND path !~ '[[:space:]]'),
    url text CHECK (url ~ '^https://[^[:space:]]+$'),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    CHECK ((path IS NOT NULL) <> (url IS NOT NULL))
);

CREATE INDEX speaker_link_speaker_position_idx ON events.speaker_link (speaker_id, position, id);
