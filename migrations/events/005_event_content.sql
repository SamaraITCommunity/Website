CREATE TABLE events.organizer (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    event_id bigint NOT NULL REFERENCES events.event (id) ON DELETE CASCADE,
    name text NOT NULL CHECK (btrim(name) <> ''),
    role text,
    company text,
    photo_url text CHECK (photo_url ~ '^https://[^[:space:]]+$'),
    photo_alt text,
    bio text,
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    CHECK ((photo_url IS NULL) = (photo_alt IS NULL))
);

CREATE TABLE events.organizer_link (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    organizer_id bigint NOT NULL REFERENCES events.organizer (id) ON DELETE CASCADE,
    label text NOT NULL CHECK (btrim(label) <> ''),
    path text CHECK (left(path, 1) = '/' AND left(path, 2) <> '//' AND strpos(path, chr(92)) = 0 AND path !~ '[[:space:]]'),
    url text CHECK (url ~ '^https://[^[:space:]]+$'),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    CHECK ((path IS NOT NULL) <> (url IS NOT NULL))
);

CREATE TABLE events.partner (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    event_id bigint NOT NULL REFERENCES events.event (id) ON DELETE CASCADE,
    name text NOT NULL CHECK (btrim(name) <> ''),
    logo_url text CHECK (logo_url ~ '^https://[^[:space:]]+$'),
    logo_alt text,
    level text CHECK (btrim(level) <> ''),
    url text CHECK (url ~ '^https://[^[:space:]]+$'),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0),
    CHECK ((logo_url IS NULL) = (logo_alt IS NULL))
);

CREATE TABLE events.faq_item (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    event_id bigint NOT NULL REFERENCES events.event (id) ON DELETE CASCADE,
    question text NOT NULL CHECK (btrim(question) <> ''),
    answer text NOT NULL CHECK (btrim(answer) <> ''),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0)
);

CREATE TABLE events.material (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    event_id bigint NOT NULL REFERENCES events.event (id) ON DELETE CASCADE,
    type text NOT NULL CHECK (type IN ('video', 'slides', 'photos', 'other')),
    title text NOT NULL CHECK (btrim(title) <> ''),
    url text NOT NULL CHECK (url ~ '^https://[^[:space:]]+$'),
    position integer NOT NULL DEFAULT 0 CHECK (position >= 0)
);

CREATE INDEX organizer_event_position_idx ON events.organizer (event_id, position, id);
CREATE INDEX organizer_link_position_idx ON events.organizer_link (organizer_id, position, id);
CREATE INDEX partner_event_position_idx ON events.partner (event_id, position, id);
CREATE INDEX faq_item_event_position_idx ON events.faq_item (event_id, position, id);
CREATE INDEX material_event_position_idx ON events.material (event_id, position, id);
