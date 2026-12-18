CREATE TABLE events.home_hero (
    singleton boolean PRIMARY KEY DEFAULT true CHECK (singleton),
    event_id bigint REFERENCES events.event (id) ON DELETE SET NULL
);

INSERT INTO events.home_hero DEFAULT VALUES;
