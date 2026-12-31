-- Places of the map that are one point, in layers: the summits so far, their kinds `peak` and `pass`. Another layer
-- needs no other tables.
CREATE TABLE landmarks (
    layer TEXT NOT NULL,
    id TEXT NOT NULL,
    kind TEXT NOT NULL,
    name TEXT NOT NULL,
    latitude DOUBLE PRECISION NOT NULL,
    longitude DOUBLE PRECISION NOT NULL,
    -- In meters; null when the map does not say.
    elevation INTEGER,
    -- The map has it no more. It is kept, as the visits to it stay.
    gone BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (layer, id)
);
CREATE INDEX landmarks_position ON landmarks (layer, latitude, longitude);

-- When a layer of a country was read from the map; `version` is another one whenever something of it changed.
CREATE TABLE landmark_readings (
    layer TEXT NOT NULL,
    country CHAR(2) NOT NULL,
    read_at TIMESTAMPTZ,
    failed_at TIMESTAMPTZ,
    version TEXT NOT NULL DEFAULT '',
    PRIMARY KEY (layer, country)
);

-- One on a border is in several countries.
CREATE TABLE landmark_countries (
    layer TEXT NOT NULL,
    country CHAR(2) NOT NULL,
    landmark TEXT NOT NULL,
    PRIMARY KEY (layer, country, landmark),
    FOREIGN KEY (layer, landmark) REFERENCES landmarks (layer, id)
);
CREATE INDEX landmark_countries_landmark ON landmark_countries (layer, landmark);

-- `meters`: how close it was.
CREATE TABLE landmark_visits (
    source TEXT NOT NULL,
    seen_id TEXT NOT NULL,
    layer TEXT NOT NULL,
    landmark TEXT NOT NULL,
    reached_at TIMESTAMPTZ NOT NULL,
    meters DOUBLE PRECISION NOT NULL,
    PRIMARY KEY (source, seen_id, layer, landmark),
    FOREIGN KEY (source, seen_id) REFERENCES seen (source, id) ON DELETE CASCADE,
    FOREIGN KEY (layer, landmark) REFERENCES landmarks (layer, id)
);
CREATE INDEX landmark_visits_landmark ON landmark_visits (layer, landmark);
