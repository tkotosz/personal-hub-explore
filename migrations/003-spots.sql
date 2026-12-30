-- The places the owner wants to visit. A place in the map is one spot at most.
CREATE TABLE spots (
    id UUID PRIMARY KEY,
    name TEXT NOT NULL,
    kind TEXT NOT NULL,
    latitude DOUBLE PRECISION NOT NULL,
    longitude DOUBLE PRECISION NOT NULL,
    map_id TEXT UNIQUE,
    country CHAR(2),
    note TEXT,
    been BOOLEAN NOT NULL,
    saved_at TIMESTAMPTZ NOT NULL
);

-- The videos and pages about a spot, in the order of `position`. One address can be on many spots.
CREATE TABLE spot_references (
    id UUID PRIMARY KEY,
    spot UUID NOT NULL REFERENCES spots (id) ON DELETE CASCADE,
    position INTEGER NOT NULL,
    address TEXT NOT NULL,
    title TEXT,
    added_at TIMESTAMPTZ NOT NULL,
    UNIQUE (spot, address)
);
