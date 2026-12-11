-- Team repositories on GitHub, requested at /repo. One row per team and year, by the slug of the team name.
-- `claim` is a random value of the request that creates the repository, so that two requests at the same time
-- cannot both create one. `status` is 'creating' while GitHub works, then 'ready'.
CREATE TABLE repo_requests (
    year INTEGER NOT NULL,
    team TEXT NOT NULL,
    repo TEXT NOT NULL,
    engine TEXT NOT NULL,
    users TEXT NOT NULL DEFAULT '[]',
    status TEXT NOT NULL DEFAULT 'creating',
    claim TEXT NOT NULL,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    PRIMARY KEY (year, team)
);
