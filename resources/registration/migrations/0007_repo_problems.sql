-- What went wrong in a request that created the repository but not all of the rest (its team, the people),
-- with the answer of GitHub, so that organisers see it and repair the request at /admin/repos. Null when nothing did.
ALTER TABLE repo_requests ADD COLUMN problem TEXT;
