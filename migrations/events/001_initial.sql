CREATE TABLE events.event_type (
    id varchar(64) PRIMARY KEY,
    label text NOT NULL CHECK (btrim(label) <> '')
);

INSERT INTO events.event_type (id, label) VALUES
    ('meetup', 'Митап'),
    ('conference', 'Конференция');

CREATE TABLE events.event (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    slug varchar(120) NOT NULL UNIQUE CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$' AND slug <> 'calendar'),
    title text NOT NULL CHECK (btrim(title) <> ''),
    summary text NOT NULL CHECK (btrim(summary) <> ''),
    description text NOT NULL CHECK (btrim(description) <> ''),
    type_id varchar(64) NOT NULL REFERENCES events.event_type (id),
    format text NOT NULL CHECK (format IN ('online', 'offline')),
    organizer text NOT NULL CHECK (organizer IN ('sitc', 'partner')),
    organizer_name text,
    city text,
    starts_at timestamptz,
    ends_at timestamptz,
    timezone text NOT NULL DEFAULT 'Europe/Samara',
    cover_url text CHECK (cover_url ~ '^https://[^[:space:]]+$'),
    cover_alt text,
    external_url text CHECK (external_url ~ '^https://[^[:space:]]+$'),
    venue_name text,
    venue_address text,
    venue_map_url text CHECK (venue_map_url ~ '^https://[^[:space:]]+$'),
    venue_directions text,
    chat_url text CHECK (chat_url ~ '^https://[^[:space:]]+$'),
    published_at timestamptz,
    CHECK (isfinite(starts_at) AND isfinite(ends_at) AND isfinite(published_at)),
    CHECK (ends_at IS NULL OR (starts_at IS NOT NULL AND ends_at > starts_at)),
    CHECK ((cover_url IS NULL) = (cover_alt IS NULL)),
    CHECK ((organizer = 'partner') = (external_url IS NOT NULL)),
    CHECK (venue_name IS NOT NULL OR (venue_address IS NULL AND venue_map_url IS NULL AND venue_directions IS NULL))
);

CREATE INDEX event_published_sort_idx ON events.event (starts_at, id) WHERE published_at IS NOT NULL;
