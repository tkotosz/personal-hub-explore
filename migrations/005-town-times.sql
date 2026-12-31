-- When a town was entered, and when its center was reached: null when it was only passed. Until the activities are
-- looked up again, which starts by itself, their towns have the time the activity started.
ALTER TABLE town_visits
    ADD COLUMN entered_at TIMESTAMPTZ,
    ADD COLUMN reached_at TIMESTAMPTZ;
UPDATE town_visits v SET entered_at = s.happened_at, reached_at = CASE WHEN v.reached THEN s.happened_at END
    FROM seen s WHERE s.source = v.source AND s.id = v.seen_id;
ALTER TABLE town_visits
    ALTER COLUMN entered_at SET NOT NULL,
    DROP COLUMN reached;
