-- The line of a spot that is a way to go: all three, or none.
ALTER TABLE spots
    ADD COLUMN route_is_exact BOOLEAN,
    ADD COLUMN route_meters DOUBLE PRECISION,
    -- a JSON array of encoded polylines
    ADD COLUMN route_lines TEXT,
    ADD CONSTRAINT spots_route_is_whole CHECK (num_nulls(route_is_exact, route_meters, route_lines) IN (0, 3));
