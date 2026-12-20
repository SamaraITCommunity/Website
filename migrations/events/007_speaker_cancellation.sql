ALTER TABLE events.speaker_application ADD COLUMN cancellation_reason text
    CHECK (cancellation_reason IS NULL OR (status = 'cancelled' AND cancellation_reason = 'account_deleted'));
