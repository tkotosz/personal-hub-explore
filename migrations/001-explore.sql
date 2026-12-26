-- The countries whose regions were asked for, and when they were read from the map.
CREATE TABLE region_readings (
    country CHAR(2) PRIMARY KEY,
    position INTEGER GENERATED ALWAYS AS IDENTITY,
    read_at TIMESTAMPTZ,
    failed_at TIMESTAMPTZ
);

-- Borders are lists of rings, each an encoded polyline. `outline` says what lies in a region, `shape` draws it.
CREATE TABLE regions (
    id TEXT PRIMARY KEY,
    country CHAR(2) NOT NULL REFERENCES region_readings (country) ON DELETE CASCADE,
    name TEXT NOT NULL,
    outline jsonb NOT NULL,
    shape jsonb NOT NULL,
    -- Asked for with every activity and photo: worked out once, as the outlines have megabytes.
    outline_version TEXT GENERATED ALWAYS AS (md5(outline::text)) STORED
);
CREATE INDEX regions_country ON regions (country);

-- Every activity and photo that was looked up. Its positions are not kept, only what it was in (`visits`).
CREATE TABLE seen (
    source TEXT NOT NULL,
    id TEXT NOT NULL,
    fingerprint TEXT NOT NULL,
    sport TEXT,
    happened_at TIMESTAMPTZ NOT NULL,
    day DATE NOT NULL,
    PRIMARY KEY (source, id)
);

-- The region is not a foreign key: a region the map has no more stays until everything was looked up again.
CREATE TABLE visits (
    source TEXT NOT NULL,
    seen_id TEXT NOT NULL,
    country CHAR(2) NOT NULL,
    region TEXT,
    FOREIGN KEY (source, seen_id) REFERENCES seen (source, id) ON DELETE CASCADE,
    UNIQUE NULLS NOT DISTINCT (source, seen_id, country, region)
);
CREATE INDEX visits_country ON visits (country);
CREATE INDEX visits_region ON visits (region);

-- What the owner said by hand: about a region, or about a whole country (no region).
CREATE TABLE marks (
    country CHAR(2) NOT NULL,
    region TEXT,
    been BOOLEAN NOT NULL,
    year INTEGER,
    UNIQUE NULLS NOT DISTINCT (country, region)
);

CREATE TABLE source_readings (
    source TEXT PRIMARY KEY,
    read_at TIMESTAMPTZ,
    asked_at TIMESTAMPTZ,
    borders TEXT NOT NULL,
    version TEXT NOT NULL,
    problem TEXT
);
