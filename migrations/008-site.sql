-- When each activity was, and whether the owner keeps it off the map of their site: of every activity there is, also one
-- that is not looked up yet, as the photos taken during one that is kept off do not count for the site either.
-- The end is null while it is not known: such an activity is not on the site yet, and one that is kept off goes on.
CREATE TABLE activity_times (
    id TEXT PRIMARY KEY,
    started_at TIMESTAMPTZ NOT NULL,
    ended_at TIMESTAMPTZ,
    off_site BOOLEAN NOT NULL
);
-- Asked for with every photo: was it taken during one of them?
CREATE INDEX activity_times_off_site ON activity_times USING gist (tstzrange(started_at, ended_at, '[]'))
    WHERE off_site;

-- The places on the map of the owner's site. One row, and only while they are shown: taking them off deletes it.
CREATE TABLE site_places (
    is_only BOOLEAN PRIMARY KEY DEFAULT TRUE CHECK (is_only),
    made_at TIMESTAMPTZ,
    -- What the owner had said when they were made; when it is another now they are made anew.
    basis TEXT NOT NULL DEFAULT '',
    -- The answer of the public API, as JSON; null until they were made once.
    places TEXT
);
