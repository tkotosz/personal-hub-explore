-- When the towns of a country were read from the map; `version` is another one whenever something of them changed.
CREATE TABLE town_readings (
    country CHAR(2) PRIMARY KEY,
    read_at TIMESTAMPTZ,
    failed_at TIMESTAMPTZ,
    version TEXT NOT NULL DEFAULT ''
);

-- The outline is a list of rings, each an encoded polyline, as a region's; `area` is the box around it. The region
-- is not a foreign key: the regions are put in place anew each time they are read.
CREATE TABLE towns (
    id TEXT PRIMARY KEY,
    country CHAR(2) NOT NULL REFERENCES town_readings (country) ON DELETE CASCADE,
    region TEXT NOT NULL,
    name TEXT NOT NULL,
    latitude DOUBLE PRECISION,
    longitude DOUBLE PRECISION,
    outline jsonb NOT NULL,
    area box NOT NULL
);
CREATE INDEX towns_country ON towns (country);
CREATE INDEX towns_region ON towns (region);
CREATE INDEX towns_area ON towns USING gist (area);

-- `reached`: near the center of the town. If not, only its border was crossed.
CREATE TABLE town_visits (
    source TEXT NOT NULL,
    seen_id TEXT NOT NULL,
    country CHAR(2) NOT NULL,
    region TEXT NOT NULL,
    town TEXT NOT NULL,
    reached BOOLEAN NOT NULL,
    PRIMARY KEY (source, seen_id, town),
    FOREIGN KEY (source, seen_id) REFERENCES seen (source, id) ON DELETE CASCADE
);
CREATE INDEX town_visits_town ON town_visits (town);

ALTER TABLE marks ADD COLUMN town TEXT;
ALTER TABLE marks DROP CONSTRAINT marks_country_region_key;
ALTER TABLE marks ADD UNIQUE NULLS NOT DISTINCT (country, region, town);
