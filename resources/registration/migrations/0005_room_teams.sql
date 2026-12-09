-- Choices are stored by the slug of the team name, so that the rooms use the same list of teams as the upload page:
-- _data/teams/YYYY.yaml, or else the confirmed registrations. Nothing was stored yet when this changed.
DROP TABLE room_assignments;

CREATE TABLE room_assignments (
    year INTEGER NOT NULL,
    team TEXT NOT NULL,
    room_id INTEGER NOT NULL REFERENCES rooms (id) ON DELETE CASCADE,
    assigned_by TEXT NOT NULL DEFAULT 'team',
    updated_at INTEGER NOT NULL,
    PRIMARY KEY (year, team)
);

CREATE INDEX room_assignments_room ON room_assignments (room_id);
