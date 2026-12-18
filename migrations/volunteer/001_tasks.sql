CREATE TABLE volunteer.project (
    id varchar(64) PRIMARY KEY CHECK (id ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    title text NOT NULL CHECK (btrim(title) <> '')
);

INSERT INTO volunteer.project (id, title) VALUES
    ('sitconf', 'SITConf'),
    ('meetups', 'Митапы SITC');

CREATE TABLE volunteer.skill (
    id varchar(64) PRIMARY KEY CHECK (id ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    label text NOT NULL CHECK (btrim(label) <> '')
);

CREATE TABLE volunteer.task (
    id varchar(120) PRIMARY KEY CHECK (id ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    event_id bigint REFERENCES events.event (id) ON DELETE CASCADE,
    project_id varchar(64) REFERENCES volunteer.project (id),
    title text NOT NULL CHECK (btrim(title) <> ''),
    summary text NOT NULL CHECK (btrim(summary) <> ''),
    description text NOT NULL CHECK (btrim(description) <> ''),
    conditions text,
    format text CHECK (format IN ('online', 'offline')),
    deadline_at timestamptz NOT NULL CHECK (isfinite(deadline_at)),
    estimated_minutes integer CHECK (estimated_minutes > 0),
    capacity integer NOT NULL CHECK (capacity >= 0),
    accepting boolean NOT NULL DEFAULT true,
    published_at timestamptz CHECK (isfinite(published_at)),
    shift_starts_at timestamptz CHECK (isfinite(shift_starts_at)),
    shift_ends_at timestamptz CHECK (isfinite(shift_ends_at)),
    contact_name text,
    contact_role text,
    contact_email text,
    contact_telegram text CHECK (contact_telegram ~ '^https://t\.me/[a-zA-Z0-9_]+/?$'),
    CHECK (event_id IS NOT NULL OR project_id IS NOT NULL),
    CHECK (shift_ends_at IS NULL OR (shift_starts_at IS NOT NULL AND shift_ends_at > shift_starts_at))
);

CREATE TABLE volunteer.task_skill (
    task_id varchar(120) NOT NULL REFERENCES volunteer.task (id) ON DELETE CASCADE,
    skill_id varchar(64) NOT NULL REFERENCES volunteer.skill (id),
    PRIMARY KEY (task_id, skill_id)
);

CREATE INDEX volunteer_task_deadline_idx ON volunteer.task (deadline_at, id) WHERE published_at IS NOT NULL;
CREATE INDEX volunteer_task_event_idx ON volunteer.task (event_id, deadline_at, id);
CREATE INDEX volunteer_task_project_idx ON volunteer.task (project_id, deadline_at, id);
CREATE INDEX volunteer_task_skill_idx ON volunteer.task_skill (skill_id, task_id);
