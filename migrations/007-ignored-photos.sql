-- Landmarks whose photos do not count: the owner said that they were not there, so the position of the photos is wrong.
CREATE TABLE landmarks_without_photos (
    layer TEXT NOT NULL,
    landmark TEXT NOT NULL,
    PRIMARY KEY (layer, landmark),
    FOREIGN KEY (layer, landmark) REFERENCES landmarks (layer, id)
);
