import { describe, expect, it } from 'vitest';
import { sha256 } from '../../resources/functions/api/_registration-logic.js';
import { handleAdminAction, handleAdminList, handleRequest, handleStatus, parseUsers, repoName } from '../../resources/functions/api/_repos-logic.js';
import { createD1 } from './d1.js';

const NOW = Date.parse('2026-12-11T18:00:00+01:00');

const config = {
    year: 2026,
    siteName: 'Test Jam',
    siteUrl: 'https://jam.example',
    active: true,
    closes: '2026-12-13T21:00:00+01:00',
    org: 'test-jam-org',
    name: '{year}-{team}',
    maxUsers: 4,
    engines: [
        { key: 'unity', label: 'Unity', template: 'template-unity' },
        { key: 'godot', label: 'Godot', template: 'template-godot' },
    ],
    teams: [
        { name: 'Big Quack', slug: 'big-quack' },
        { name: 'Bug Busters', slug: 'bug-busters' },
    ],
    from: 'noreply@jam.example',
    replyTo: 'info@jam.example',
};

const env = () => ({ JAM_DB: createD1(), JAM_GITHUB_TOKEN: 'gh-token', JAM_REPO_CODE: 'Quack42', EMAIL_API_TOKEN: 'mail-token', CF_ACCOUNT_ID: 'account' });

/**
 * A small GitHub: known users, repositories and teams by name. Records every call, and the mails sent.
 */
function fakeGitHub({ users = ['octocat', 'MonaLisa', 'hubot'], repos = [], teams = [], down = false, teamFailures = 0, owners = [] } = {}) {
    const calls = [];
    const mails = [];
    const state = { repos: new Set(repos), teams: new Map(teams.map((name) => [name, new Set()])), access: new Map(), teamFailures };
    const reply = (status, body = {}) => (status === 204 ? new Response(null, { status }) : Response.json(body, { status }));

    const fetch = async (url, init = {}) => {
        if (url.startsWith('https://api.cloudflare.com/')) {
            mails.push(JSON.parse(init.body));
            return Response.json({ success: true });
        }
        const method = init.method ?? 'GET';
        const path = url.replace('https://api.github.com', '');
        const body = init.body ? JSON.parse(init.body) : {};
        calls.push(`${method} ${path}`);
        if (down) {
            return reply(500);
        }
        let match;
        if (method === 'GET' && (match = path.match(/^\/users\/([^/]+)$/))) {
            const user = users.find((item) => item.toLowerCase() === decodeURIComponent(match[1]).toLowerCase());
            return user ? reply(200, { login: user }) : reply(404);
        }
        if (method === 'POST' && (match = path.match(/^\/repos\/test-jam-org\/(template-[a-z]+)\/generate$/))) {
            if (state.repos.has(body.name)) {
                return reply(422, { message: 'Name already exists on this account' });
            }
            state.repos.add(body.name);
            return reply(201, { name: body.name, private: body.private, template: match[1] });
        }
        if (method === 'GET' && (match = path.match(/^\/orgs\/test-jam-org\/teams\/([^/]+)$/))) {
            return state.teams.has(match[1]) ? reply(200, { slug: match[1] }) : reply(404, { message: 'Not Found' });
        }
        if (method === 'GET' && (match = path.match(/^\/repos\/test-jam-org\/([^/]+)$/))) {
            return state.repos.has(match[1]) ? reply(200, { name: match[1] }) : reply(404, { message: 'Not Found' });
        }
        if (method === 'POST' && path === '/orgs/test-jam-org/teams') {
            if (state.teamFailures > 0) {
                state.teamFailures--;
                return reply(502, { message: 'Server Error' });
            }
            if (state.teams.has(body.name)) {
                return reply(422, { message: 'Name must be unique for this org' });
            }
            state.teams.set(body.name, new Set());
            return reply(201, { slug: body.name });
        }
        if (method === 'PUT' && (match = path.match(/^\/orgs\/test-jam-org\/teams\/([^/]+)\/repos\/test-jam-org\/([^/]+)$/))) {
            if (!state.teams.has(match[1]) || !state.repos.has(match[2])) {
                return reply(404);
            }
            state.access.set(match[1], `${match[2]}:${body.permission}`);
            return reply(204);
        }
        if (method === 'PUT' && (match = path.match(/^\/orgs\/test-jam-org\/teams\/([^/]+)\/memberships\/([^/]+)$/))) {
            if (!state.teams.has(match[1])) {
                return reply(404);
            }
            state.teams.get(match[1]).add(`${decodeURIComponent(match[2])}:${body.role}`);
            return reply(200, { state: 'pending', role: body.role });
        }
        if (method === 'DELETE' && (match = path.match(/^\/orgs\/test-jam-org\/teams\/([^/]+)\/memberships\/([^/]+)$/))) {
            const members = state.teams.get(match[1]);
            const entry = [...(members ?? [])].find((item) => item.split(':')[0].toLowerCase() === decodeURIComponent(match[2]).toLowerCase());
            if (!entry) {
                return reply(404);
            }
            members.delete(entry);
            return reply(204);
        }
        if ((match = path.match(/^\/orgs\/test-jam-org\/memberships\/([^/]+)$/))) {
            const user = decodeURIComponent(match[1]).toLowerCase();
            if (owners.some((item) => item.toLowerCase() === user)) {
                return method === 'GET' ? reply(200, { state: 'active', role: 'admin' }) : reply(500);
            }
            const inTeam = [...state.teams.values()].some((members) => [...members].some((item) => item.split(':')[0].toLowerCase() === user));
            const left = state.left ??= new Set();
            if (method === 'DELETE') {
                left.add(user);
                return reply(204);
            }
            return inTeam || !left.has(user) ? reply(200, { state: 'pending', role: 'member' }) : reply(404);
        }
        if (method === 'PATCH' && (match = path.match(/^\/repos\/test-jam-org\/([^/]+)$/))) {
            if (!state.repos.has(match[1])) {
                return reply(404);
            }
            if (state.repos.has(body.name)) {
                return reply(422);
            }
            state.repos.delete(match[1]);
            state.repos.add(body.name);
            return reply(200, { name: body.name });
        }
        if (method === 'PATCH' && (match = path.match(/^\/orgs\/test-jam-org\/teams\/([^/]+)$/))) {
            if (!state.teams.has(match[1])) {
                return reply(404);
            }
            if (state.teams.has(body.name)) {
                return reply(422);
            }
            state.teams.set(body.name, state.teams.get(match[1]));
            state.teams.delete(match[1]);
            return reply(200, { slug: body.name });
        }
        return reply(500, { message: `unexpected ${method} ${path}` });
    };

    return { deps: { fetch, now: NOW, sleep: async () => {} }, calls, mails, state };
}

const post = (body) => new Request('https://jam.example/api/repos', { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body) });
const admin = (body) => new Request('https://jam.example/api/admin/repos', { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body) });

async function confirm(e, name, email) {
    await e.JAM_DB.prepare(`INSERT INTO registrations (id, year, team_name, contact_email, wish, placement, status, people, onsite_people,
            edit_token_hash, consent_at, created_at, updated_at, purge_after) VALUES (?, 2026, ?, ?, 'onsite_preferred', 'onsite', 'confirmed', 3, 3, ?, 0, 0, 0, 0)`)
        .bind(`id-${name}`, name, email, await sha256(name)).run();
}

const request = (overrides = {}) => ({ team: 'big-quack', engine: 'unity', users: ['@octocat', 'monalisa'], code: ' quack42 ', ...overrides });

async function call(handler, ...args) {
    const response = await handler(...args);

    return { status: response.status, body: await response.json() };
}

describe('the usernames of a request', () => {
    it('accepts names with @, profile links and any separator, each once', () => {
        expect(parseUsers('@octocat, https://github.com/MonaLisa/\nmonalisa  hubot', 10))
            .toEqual({ users: ['octocat', 'MonaLisa', 'hubot'], invalid: [], tooMany: false });
    });

    it('finds names GitHub does not allow, and too many names', () => {
        expect(parseUsers(['good-name', '-bad', 'a--b', 'x'.repeat(40)], 10).invalid).toEqual(['-bad', 'a--b', 'x'.repeat(40)]);
        expect(parseUsers(['a', 'b', 'c'], 2).tooMany).toBe(true);
    });

    it('names the repository by year and team', () => {
        expect(repoName(config, { slug: 'big-quack' })).toBe('2026-big-quack');
        expect(repoName({ ...config, name: 'hgj-{team}' }, { slug: 'big-quack' })).toBe('hgj-big-quack');
    });
});

describe('requesting a repository', () => {
    it('refuses the name of the team as usernames', async () => {
        const e = env();
        const github = fakeGitHub({ users: ['Big', 'Quack'] });

        expect(await call(handleRequest, post(request({ users: 'Big Quack' })), e, github.deps, config))
            .toEqual({ status: 422, body: { error: 'team_name' } });
        expect(github.calls).toEqual([]);
    });

    it('creates the repository and its team, adds the people and mails the contact of the team', async () => {
        const e = env();
        await confirm(e, 'Big Quack', 'quack@example.org');
        const github = fakeGitHub();

        const result = await call(handleRequest, post(request()), e, github.deps, config);

        expect(result.status).toBe(201);
        expect(result.body).toEqual({ repo: '2026-big-quack', url: 'https://github.com/test-jam-org/2026-big-quack', invited: ['octocat', 'MonaLisa'], failed: [] });
        expect(github.state.repos.has('2026-big-quack')).toBe(true);
        expect(github.calls).toContain('POST /repos/test-jam-org/template-unity/generate');
        expect(github.state.access.get('2026-big-quack')).toBe('2026-big-quack:admin');
        expect([...github.state.teams.get('2026-big-quack')]).toEqual(['octocat:maintainer', 'MonaLisa:maintainer']);
        expect(github.mails).toHaveLength(1);
        expect(github.mails[0].to).toBe('quack@example.org');
        expect(github.mails[0].text).toContain('https://github.com/test-jam-org/2026-big-quack');
        expect(github.mails[0].text).toContain('octocat, MonaLisa');

        const status = await call(handleStatus, new Request('https://jam.example/api/repos'), e, github.deps, config);
        expect(status.body.teams.find((team) => team.slug === 'big-quack').request).toEqual({
            repo: '2026-big-quack', url: 'https://github.com/test-jam-org/2026-big-quack', engine: 'unity', status: 'ready',
        });
        expect(JSON.stringify(status.body)).not.toContain('octocat');
    });

    it('gives each team one repository', async () => {
        const e = env();
        const github = fakeGitHub();
        await call(handleRequest, post(request()), e, github.deps, config);

        const again = await call(handleRequest, post(request({ engine: 'godot', users: ['hubot'] })), e, github.deps, config);

        expect(again.status).toBe(409);
        expect(again.body.error).toBe('exists');
        expect(github.calls.filter((item) => item.endsWith('/generate'))).toHaveLength(1);
    });

    it('lets only one of two requests at the same time create the repository', async () => {
        const e = env();
        const github = fakeGitHub();

        const results = await Promise.all([
            call(handleRequest, post(request()), e, github.deps, config),
            call(handleRequest, post(request({ users: ['hubot'] })), e, github.deps, config),
        ]);

        expect(results.map((item) => item.status).sort()).toEqual([201, 409]);
        expect(github.calls.filter((item) => item.endsWith('/generate'))).toHaveLength(1);
    });

    it('refuses a wrong code, an unknown team or engine, and closed requests', async () => {
        const e = env();
        const github = fakeGitHub();

        expect((await call(handleRequest, post(request({ code: 'nope' })), e, github.deps, config)).body.error).toBe('code');
        expect((await call(handleRequest, post(request({ team: 'nobody' })), e, github.deps, config)).body.error).toBe('not_found');
        expect((await call(handleRequest, post(request({ engine: 'gamemaker' })), e, github.deps, config)).body.error).toBe('engine');
        expect((await call(handleRequest, post(request()), e, { ...github.deps, now: Date.parse('2026-12-13T21:01:00+01:00') }, config)).body.error).toBe('closed');
        expect(github.calls).toEqual([]);
    });

    it('checks the usernames before it creates anything', async () => {
        const e = env();
        const github = fakeGitHub();

        const unknown = await call(handleRequest, post(request({ users: ['octocat', 'octokat'] })), e, github.deps, config);
        const invalid = await call(handleRequest, post(request({ users: ['not a name!'] })), e, github.deps, config);
        const many = await call(handleRequest, post(request({ users: ['a', 'b', 'c', 'd', 'e'] })), e, github.deps, config);
        const none = await call(handleRequest, post(request({ users: [] })), e, github.deps, config);

        expect(unknown.body).toEqual({ error: 'unknown_users', users: ['octokat'] });
        expect(invalid.body.error).toBe('invalid_users');
        expect(many.body).toEqual({ error: 'too_many_users', max: 4 });
        expect(none.body.error).toBe('no_users');
        expect(github.calls.some((item) => item.endsWith('/generate'))).toBe(false);
        expect(await e.JAM_DB.prepare('SELECT * FROM repo_requests').first()).toBeNull();
    });

    it('gives the team free again when GitHub has a repository of that name or fails', async () => {
        const e = env();
        const taken = await call(handleRequest, post(request()), e, fakeGitHub({ repos: ['2026-big-quack'] }).deps, config);
        expect(taken).toEqual({ status: 409, body: { error: 'repo_taken' } });

        const down = await call(handleRequest, post(request()), e, fakeGitHub({ down: true }).deps, config);
        expect(down).toEqual({ status: 502, body: { error: 'github' } });

        expect((await call(handleRequest, post(request()), e, fakeGitHub().deps, config)).status).toBe(201);
    });

    it('takes the team of that name when it is there already', async () => {
        const github = fakeGitHub({ teams: ['2026-big-quack'] });

        expect((await call(handleRequest, post(request()), env(), github.deps, config)).status).toBe(201);
        expect(github.state.access.get('2026-big-quack')).toBe('2026-big-quack:admin');
    });

    it('is not available without its secrets or organisation', async () => {
        const github = fakeGitHub();

        expect((await call(handleStatus, new Request('https://jam.example/api/repos'), { ...env(), JAM_GITHUB_TOKEN: '' }, github.deps, config)).status).toBe(503);
        expect((await call(handleRequest, post(request()), env(), github.deps, { ...config, org: '' })).status).toBe(503);
    });
});

describe('a request that GitHub breaks off', () => {
    it('tries to create the team again', async () => {
        const e = env();
        const github = fakeGitHub({ teamFailures: 2 });

        const result = await call(handleRequest, post(request()), e, github.deps, config);

        expect(result.body.failed).toEqual([]);
        expect([...github.state.teams.get('2026-big-quack')]).toEqual(['octocat:maintainer', 'MonaLisa:maintainer']);
        expect((await call(handleAdminList, e, github.deps, config)).body.teams[0].request).toMatchObject({ status: 'ready', problem: null });
    });

    it('marks the request incomplete with the answer of GitHub, and organisers repair it', async () => {
        const e = env();
        const github = fakeGitHub({ teamFailures: 3 });

        const result = await call(handleRequest, post(request()), e, github.deps, config);
        const list = (await call(handleAdminList, e, github.deps, config)).body.teams;
        const status = (await call(handleStatus, new Request('https://jam.example/api/repos'), e, github.deps, config)).body.teams;

        expect(result.status).toBe(201);
        expect(result.body.failed).toEqual(['octocat', 'MonaLisa']);
        expect(github.state.teams.has('2026-big-quack')).toBe(false);
        expect(list[0].request).toMatchObject({ status: 'incomplete', problem: 'Creating the team failed: 502 Server Error' });
        expect(status[0].request).not.toHaveProperty('problem');

        const repaired = await call(handleAdminAction, admin({ action: 'repair', team: 'big-quack' }), e, github.deps, config);

        expect(repaired.body).toEqual({ status: 'ready', problem: null, invited: ['octocat', 'MonaLisa'], failed: [] });
        expect(github.state.access.get('2026-big-quack')).toBe('2026-big-quack:admin');
        expect([...github.state.teams.get('2026-big-quack')]).toEqual(['octocat:maintainer', 'MonaLisa:maintainer']);
        expect((await call(handleAdminList, e, github.deps, config)).body.teams[0].request).toMatchObject({ status: 'ready', problem: null });
    });

    it('cannot repair a repository that was deleted on GitHub', async () => {
        const e = env();
        const github = fakeGitHub();
        await call(handleRequest, post(request()), e, github.deps, config);
        github.state.repos.delete('2026-big-quack');

        expect(await call(handleAdminAction, admin({ action: 'repair', team: 'big-quack' }), e, github.deps, config))
            .toEqual({ status: 409, body: { error: 'repo_missing' } });
    });
});

describe('repositories for organisers', () => {
    async function withRepo() {
        const e = env();
        await confirm(e, 'Big Quack', 'quack@example.org');
        await confirm(e, 'Bug Busters', 'bugs@example.org');
        const github = fakeGitHub();
        await call(handleRequest, post(request()), e, github.deps, config);
        github.mails.length = 0;

        return { e, github };
    }

    it('lists the teams with their repository and people', async () => {
        const { e, github } = await withRepo();

        const list = await call(handleAdminList, e, github.deps, config);

        expect(list.body.teams.map((team) => [team.slug, team.request?.users ?? null])).toEqual([['big-quack', ['octocat', 'MonaLisa']], ['bug-busters', null]]);
    });

    it('moves a repository to the team that requested it, and mails that team', async () => {
        const { e, github } = await withRepo();

        const moved = await call(handleAdminAction, admin({ action: 'move', team: 'big-quack', to: 'bug-busters' }), e, github.deps, config);

        expect(moved).toEqual({ status: 200, body: { team: 'bug-busters', repo: '2026-bug-busters' } });
        expect(github.state.repos.has('2026-bug-busters')).toBe(true);
        expect(github.state.teams.has('2026-bug-busters')).toBe(true);
        expect(github.mails.map((mail) => mail.to)).toEqual(['bugs@example.org']);
        const list = (await call(handleAdminList, e, github.deps, config)).body.teams;
        expect(list.find((team) => team.slug === 'big-quack').request).toBeNull();
        expect(list.find((team) => team.slug === 'bug-busters').request.repo).toBe('2026-bug-busters');
        expect((await call(handleRequest, post(request()), e, github.deps, config)).status).toBe(201);
    });

    it('does not move a repository to a team that has one', async () => {
        const { e, github } = await withRepo();
        await call(handleRequest, post(request({ team: 'bug-busters', users: ['hubot'] })), e, github.deps, config);

        expect((await call(handleAdminAction, admin({ action: 'move', team: 'big-quack', to: 'bug-busters' }), e, github.deps, config)).body.error).toBe('target_has_repo');
    });

    it('releases a repository under a new name, so the team can request again', async () => {
        const { e, github } = await withRepo();
        github.state.repos.add('2026-big-quack-released-1');

        const released = await call(handleAdminAction, admin({ action: 'release', team: 'big-quack' }), e, github.deps, config);

        expect(released).toEqual({ status: 200, body: { released: 'big-quack', repo: '2026-big-quack-released-2' } });
        expect(github.state.teams.has('2026-big-quack-released-2')).toBe(true);
        expect((await call(handleRequest, post(request({ engine: 'godot' })), e, github.deps, config)).status).toBe(201);
    });

    it('adds more people to the team of a repository', async () => {
        const { e, github } = await withRepo();

        const added = await call(handleAdminAction, admin({ action: 'invite', team: 'big-quack', users: 'hubot, octocat' }), e, github.deps, config);

        expect(added.body).toEqual({ invited: ['hubot', 'octocat'], failed: [] });
        const list = (await call(handleAdminList, e, github.deps, config)).body.teams;
        expect(list.find((team) => team.slug === 'big-quack').request.users).toEqual(['octocat', 'MonaLisa', 'hubot']);
    });

    it('removes people from the team and the organisation, and from the request', async () => {
        const { e, github } = await withRepo();

        const removed = await call(handleAdminAction, admin({ action: 'remove', team: 'big-quack', users: '@MonaLisa' }), e, github.deps, config);

        expect(removed.body).toEqual({ removed: ['MonaLisa'], failed: [] });
        expect([...github.state.teams.get('2026-big-quack')]).toEqual(['octocat:maintainer']);
        expect(github.calls).toContain('DELETE /orgs/test-jam-org/memberships/MonaLisa');
        const list = (await call(handleAdminList, e, github.deps, config)).body.teams;
        expect(list.find((team) => team.slug === 'big-quack').request.users).toEqual(['octocat']);
    });

    it('keeps people in the organisation who are in another request, and owners', async () => {
        const { e, github } = await withRepo();
        await call(handleRequest, post(request({ team: 'bug-busters', users: ['octocat'] })), e, github.deps, config);
        const owner = fakeGitHub({ owners: ['MonaLisa'] });
        owner.state.teams = github.state.teams;

        await call(handleAdminAction, admin({ action: 'remove', team: 'big-quack', users: 'octocat' }), e, github.deps, config);
        const kept = await call(handleAdminAction, admin({ action: 'remove', team: 'big-quack', users: 'MonaLisa' }), e, owner.deps, config);

        expect(kept.body).toEqual({ removed: ['MonaLisa'], failed: [] });
        expect(github.calls).not.toContain('DELETE /orgs/test-jam-org/memberships/octocat');
        expect(owner.calls).not.toContain('DELETE /orgs/test-jam-org/memberships/MonaLisa');
        expect([...github.state.teams.get('2026-bug-busters')]).toEqual(['octocat:maintainer']);
        expect([...github.state.teams.get('2026-big-quack')]).toEqual([]);
    });

    it('refuses unknown actions', async () => {
        const { e, github } = await withRepo();

        expect((await call(handleAdminAction, admin({ action: 'delete' }), e, github.deps, config)).status).toBe(400);
    });
});
