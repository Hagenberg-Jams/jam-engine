-- Rooms on site, and the room each team chose before the jam. Organisers manage the rooms on the admin page.
CREATE TABLE rooms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    year INTEGER NOT NULL,
    name TEXT NOT NULL,
    features TEXT NOT NULL DEFAULT '',
    seats INTEGER NOT NULL,
    max_teams INTEGER NOT NULL,
    position INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);

CREATE UNIQUE INDEX rooms_year_name ON rooms (year, name);

-- One room per team. The rows go with the registration or the room.
CREATE TABLE room_assignments (
    registration_id TEXT PRIMARY KEY REFERENCES registrations (id) ON DELETE CASCADE,
    room_id INTEGER NOT NULL REFERENCES rooms (id) ON DELETE CASCADE,
    assigned_by TEXT NOT NULL DEFAULT 'team',
    updated_at INTEGER NOT NULL
);

CREATE INDEX room_assignments_room ON room_assignments (room_id);
