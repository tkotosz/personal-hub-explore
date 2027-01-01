-- A photo taken during an activity waits for its end, so every activity is asked for, not only those kept off the site.
CREATE INDEX activity_times_during ON activity_times USING gist (tstzrange(started_at, ended_at, '[]'));
DROP INDEX activity_times_off_site;

-- How often something that was looked up, or an activity of the list, was found to be another one or gone. What it was in
-- may be on the owner's site, so the places there are made anew then.
CREATE TABLE seen_changes (
    is_only BOOLEAN PRIMARY KEY DEFAULT TRUE CHECK (is_only),
    times BIGINT NOT NULL DEFAULT 0
);
INSERT INTO seen_changes DEFAULT VALUES;
