-- Whether each activity was on the roads of a game: its places leave the owner's site with the next list of activities, before
-- it is looked up again. Those known so far are told by that list too.
ALTER TABLE activity_times ADD COLUMN is_virtual BOOLEAN NOT NULL DEFAULT FALSE;
