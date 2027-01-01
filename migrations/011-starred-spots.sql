-- The spots the owner really dreams of.
ALTER TABLE spots ADD COLUMN is_starred BOOLEAN NOT NULL DEFAULT FALSE;
