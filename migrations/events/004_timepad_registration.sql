ALTER TABLE events.event
    ADD COLUMN timepad_event_id text,
    ADD COLUMN timepad_fallback_url text,
    ADD COLUMN timepad_registration_status text,
    ADD CONSTRAINT event_timepad_registration_check CHECK (
        (timepad_event_id IS NULL AND timepad_fallback_url IS NULL AND timepad_registration_status IS NULL)
        OR (
            organizer = 'sitc'
            AND timepad_event_id IS NOT NULL
            AND timepad_event_id ~ '^[1-9][0-9]*$'
            AND timepad_fallback_url IS NOT NULL
            AND timepad_fallback_url ~ ('^https://([a-z0-9-]+\.)*timepad\.ru/event/' || timepad_event_id || '/?$')
            AND timepad_registration_status IS NOT NULL
            AND timepad_registration_status IN ('open', 'closed')
        )
    );
