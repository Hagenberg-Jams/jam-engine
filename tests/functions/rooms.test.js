import { describe, expect, it } from 'vitest';
import { handleAdminAction as handleRegistrationAction, sha256 } from '../../resources/functions/api/_registration-logic.js';
import { handleAdminAction, handleAdminList, handleChoose, handleStatus, validateRoom } from '../../resources/functions/api/_rooms-logic.js';
import { createD1 } from './d1.js';

const NOW = Date.parse('2026-12-10T12:00:00+01:00');

const config = {
    year: 2026,
    siteName: 'Test Jam',
    siteUrl: 'https://jam.example',
    active: true,
    closes: '2026-12-12T09:00:00+01:00',
    defaults: [
        { name: 'GST', features: 'Computers, graphic tablets', seats: 10, max_teams: 2 },
        { name: 'DMS', features: 'Computers', seats: 6, max_teams: 1 },
    ],
    from: 'noreply@jam.example',
    replyTo: 'info@jam.example',
};

function fakeDeps({ now = NOW, mail = true } = {}) {
    const mails = [];
    const fetch = async (url, init) => {
        mails.push(JSON.parse(init.body));

        return Response.json({ success: mail }, { status: mail ? 200 : 500 });
    };

    return { fetch, now, mails };
}

const env = () => ({ JAM_DB: createD1(), EMAIL_API_TOKEN: 'mail-token', CF_ACCOUNT_ID: 'account' });

/** Stores a registration directly. Returns its id and private link. */
async function register(env, name, { onsite = 3, status = 'confirmed', placement = 'onsite', year = 2026 } = {}) {
    const id = `id-${name}`;
    const token = `token-${name}`;
    await env.JAM_DB.prepare(`INSERT INTO registrations (id, year, team_name, contact_email, wish, placement, status, people, onsite_people,
            edit_token_hash, consent_at, created_at, updated_at, purge_after) VALUES (?, ?, ?, ?, 'onsite_preferred', ?, ?, ?, ?, ?, 0, 0, 0, 0)`)
        .bind(id, year, name, `${name.toLowerCase()}@example.org`, placement, status, onsite, onsite, await sha256(token)).run();

    return { id, token };
}

const request = (method, token, body) => new Request('https://jam.example/api/rooms', {
    method,
    headers: { 'content-type': 'application/json', ...(token ? { authorization: `Bearer ${token}` } : {}) },
    body: body === undefined ? undefined : JSON.stringify(body),
});

const admin = (body) => new Request('https://jam.example/api/admin/rooms', {
    method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body),
});

async function status(env, token, deps = fakeDeps()) {
    return (await handleStatus(request('GET', token), env, deps, config)).json();
}

const roomId = async (env, name) => (await status(env)).rooms.find((room) => room.name === name).id;

describe('rooms for the teams', () => {
    it('starts a year with the rooms of the config, once', async () => {
        const e = env();
        const first = await status(e);
        await status(e);

        expect(first.rooms.map((room) => [room.name, room.seats, room.max_teams, room.free])).toEqual([['GST', 10, 2, 10], ['DMS', 6, 1, 6]]);
        expect(Number((await e.JAM_DB.prepare('SELECT COUNT(*) AS n FROM rooms').first()).n)).toBe(2);
        expect(first.team).toBeNull();
    });

    it('lists only confirmed teams on site, without internal fields', async () => {
        const e = env();
        await register(e, 'Alpha');
        await register(e, 'Pending', { status: 'pending' });
        await register(e, 'Remote', { placement: 'remote', onsite: 0 });
        await register(e, 'Old', { year: 2025 });

        const result = await status(e);

        expect(result.unassigned).toEqual([{ name: 'Alpha', slug: 'alpha', people: 3 }]);
    });

    it('lets a team choose, move and leave a room with its private link', async () => {
        const e = env();
        const { token } = await register(e, 'Alpha', { onsite: 4 });
        const gst = await roomId(e, 'GST');
        const dms = await roomId(e, 'DMS');

        expect((await handleChoose(request('POST', token, { room: gst }), e, fakeDeps(), config)).status).toBe(200);
        let result = await status(e, token);
        expect(result.team).toEqual({ name: 'Alpha', slug: 'alpha', people: 4, room: gst, reason: null });
        expect(result.rooms[0]).toMatchObject({ taken: 4, free: 6, teams: [{ name: 'Alpha', slug: 'alpha', people: 4 }] });

        await handleChoose(request('POST', token, { room: dms }), e, fakeDeps(), config);
        result = await status(e, token);
        expect(result.team.room).toBe(dms);
        expect(result.rooms[0].teams).toEqual([]);

        await handleChoose(request('POST', token, { room: null }), e, fakeDeps(), config);
        expect((await status(e, token)).team.room).toBeNull();
    });

    it('refuses a room without enough seats or with the most teams', async () => {
        const e = env();
        const a = await register(e, 'Alpha', { onsite: 5 });
        const b = await register(e, 'Bravo', { onsite: 6 });
        const c = await register(e, 'Charlie', { onsite: 2 });
        const d = await register(e, 'Delta', { onsite: 1 });
        const gst = await roomId(e, 'GST');
        const dms = await roomId(e, 'DMS');

        await handleChoose(request('POST', a.token, { room: gst }), e, fakeDeps(), config);
        const tooBig = await handleChoose(request('POST', b.token, { room: gst }), e, fakeDeps(), config);
        expect(tooBig.status).toBe(409);
        expect(await tooBig.json()).toEqual({ error: 'full' });

        await handleChoose(request('POST', c.token, { room: gst }), e, fakeDeps(), config);
        // Two teams are the most for GST, even with seats left.
        expect((await handleChoose(request('POST', d.token, { room: gst }), e, fakeDeps(), config)).status).toBe(409);

        // A team that is in the room already does not count against itself.
        expect((await handleChoose(request('POST', a.token, { room: gst }), e, fakeDeps(), config)).status).toBe(200);
        expect((await handleChoose(request('POST', b.token, { room: dms }), e, fakeDeps(), config)).status).toBe(200);
        expect((await status(e)).rooms.map((room) => room.teams.map((team) => team.name))).toEqual([['Alpha', 'Charlie'], ['Bravo']]);
    });

    it('does not count teams that were declined after they chose', async () => {
        const e = env();
        const a = await register(e, 'Alpha', { onsite: 6 });
        const b = await register(e, 'Bravo', { onsite: 6 });
        const dms = await roomId(e, 'DMS');
        await handleChoose(request('POST', a.token, { room: dms }), e, fakeDeps(), config);
        await e.JAM_DB.prepare("UPDATE registrations SET status = 'declined' WHERE id = ?").bind(a.id).run();

        expect((await handleChoose(request('POST', b.token, { room: dms }), e, fakeDeps(), config)).status).toBe(200);
        expect((await status(e)).rooms[1].teams).toEqual([{ name: 'Bravo', slug: 'bravo', people: 6 }]);
    });

    it('lets anyone of a team choose by the team from the list, but only teams on site', async () => {
        const e = env();
        await register(e, 'Die Pixel-Piraten!');
        await register(e, 'Pending', { status: 'pending' });
        const gst = await roomId(e, 'GST');
        const choose = (team) => handleChoose(request('POST', null, { team, room: gst }), e, fakeDeps(), config);

        expect((await status(e)).unassigned).toEqual([{ name: 'Die Pixel-Piraten!', slug: 'die-pixel-piraten', people: 3 }]);
        expect((await choose('die-pixel-piraten')).status).toBe(200);
        expect((await status(e)).rooms[0].teams.map((team) => team.name)).toEqual(['Die Pixel-Piraten!']);
        expect((await choose('pending')).status).toBe(404);
        expect((await choose('nobody')).status).toBe(404);
        expect((await choose(undefined)).status).toBe(404);
    });

    it('tells pending and remote teams why they cannot choose, and refuses unknown links', async () => {
        const e = env();
        const pending = await register(e, 'Pending', { status: 'pending' });
        const remote = await register(e, 'Remote', { placement: 'remote', onsite: 0 });
        const gst = await roomId(e, 'GST');

        expect((await status(e, pending.token)).team.reason).toBe('not_confirmed');
        expect((await status(e, remote.token)).team.reason).toBe('remote');
        expect(await (await handleChoose(request('POST', pending.token, { room: gst }), e, fakeDeps(), config)).json()).toEqual({ error: 'not_confirmed' });
        expect((await handleStatus(request('GET', 'wrong'), e, fakeDeps(), config)).status).toBe(404);
        expect((await handleChoose(request('POST', 'wrong', { room: gst }), e, fakeDeps(), config)).status).toBe(404);
    });

    it('closes for teams at the start of the jam', async () => {
        const e = env();
        const { token } = await register(e, 'Alpha');
        const gst = await roomId(e, 'GST');
        const later = fakeDeps({ now: Date.parse('2026-12-12T09:01:00+01:00') });

        expect((await status(e, token, later)).open).toBe(false);
        expect((await handleChoose(request('POST', token, { room: gst }), e, later, config)).status).toBe(403);
    });
});

describe('rooms for the organisers', () => {
    it('validates rooms', () => {
        expect(validateRoom({ name: ' Lab ', seats: 20, max_teams: 4 })).toEqual({ errors: [], room: { name: 'Lab', features: '', seats: 20, max_teams: 4, position: 0 } });
        expect(validateRoom({ name: '', seats: 0, max_teams: 1.5 }).errors).toEqual(['name', 'seats', 'max_teams']);
    });

    it('adds, changes and deletes rooms, and the teams of a deleted room have none', async () => {
        const e = env();
        const deps = fakeDeps();
        const { token } = await register(e, 'Alpha');
        await status(e);

        expect((await handleAdminAction(admin({ action: 'create', room: { name: 'SAIL', seats: 24, max_teams: 4 } }), e, deps, config)).status).toBe(201);
        expect((await handleAdminAction(admin({ action: 'create', room: { name: 'sail', seats: 24, max_teams: 4 } }), e, deps, config)).status).toBe(409);
        const sail = await roomId(e, 'SAIL');
        await handleChoose(request('POST', token, { room: sail }), e, deps, config);

        await handleAdminAction(admin({ action: 'update', id: sail, room: { name: 'SR1.SAIL', features: 'No computers', seats: 2, max_teams: 4, position: 0 } }), e, deps, config);
        let list = await (await handleAdminList(e, deps, config)).json();
        expect(list.rooms.map((room) => room.name)).toEqual(['SR1.SAIL', 'GST', 'DMS']);
        // Fewer seats than the teams in it need is allowed, the admin page shows it.
        expect(list.rooms[0]).toMatchObject({ seats: 2, taken: 3, free: 0, features: 'No computers' });

        await handleAdminAction(admin({ action: 'delete', id: sail }), e, deps, config);
        list = await (await handleAdminList(e, deps, config)).json();
        expect(list.rooms).toHaveLength(2);
        expect(list.unassigned).toEqual([{ name: 'Alpha', slug: 'alpha', people: 3, assigned_by: null }]);
    });

    it('puts teams into rooms without the limits', async () => {
        const e = env();
        const deps = fakeDeps();
        const a = await register(e, 'Alpha', { onsite: 6 });
        const b = await register(e, 'Bravo', { onsite: 6 });
        const dms = await roomId(e, 'DMS');

        await handleAdminAction(admin({ action: 'assign', team: 'alpha', room: dms }), e, deps, config);
        await handleAdminAction(admin({ action: 'assign', team: 'bravo', room: dms }), e, deps, config);
        const list = await (await handleAdminList(e, deps, config)).json();

        expect(list.rooms[1]).toMatchObject({ taken: 12, teams: [{ name: 'Alpha', assigned_by: 'organisers' }, { name: 'Bravo', assigned_by: 'organisers' }] });

        await handleAdminAction(admin({ action: 'assign', team: 'alpha', room: null }), e, deps, config);
        expect((await (await handleAdminList(e, deps, config)).json()).unassigned.map((team) => team.name)).toEqual(['Alpha']);
    });

    it('mails teams without a room a new link, which replaces the old one', async () => {
        const e = env();
        const deps = fakeDeps();
        const a = await register(e, 'Alpha');
        const b = await register(e, 'Bravo');
        await handleChoose(request('POST', b.token, { room: await roomId(e, 'GST') }), e, deps, config);

        const result = await (await handleAdminAction(admin({ action: 'links' }), e, deps, config)).json();

        expect(result).toEqual({ mailed: 1, failed: [] });
        expect(deps.mails).toHaveLength(1);
        expect(deps.mails[0].to).toBe('alpha@example.org');
        expect(deps.mails[0].text).toContain('3 seats on site').toContain('Saturday 12 December');
        const token = deps.mails[0].text.match(/rooms#([A-Za-z0-9_-]+)/)[1];
        expect((await status(e, token)).team.name).toBe('Alpha');
        expect((await handleStatus(request('GET', a.token), e, deps, config)).status).toBe(404);
    });

    it('keeps the old link when the mail fails', async () => {
        const e = env();
        const a = await register(e, 'Alpha');

        const result = await (await handleAdminAction(admin({ action: 'link', team: 'alpha' }), e, fakeDeps({ mail: false }), config)).json();

        expect(result).toEqual({ mailed: 0, failed: ['Alpha'] });
        expect((await status(e, a.token)).team.name).toBe('Alpha');
    });

    it('ignores the choice of a team that left the list', async () => {
        const e = env();
        const a = await register(e, 'Alpha', { onsite: 6 });
        const b = await register(e, 'Bravo', { onsite: 6 });
        const dms = await roomId(e, 'DMS');
        await handleChoose(request('POST', a.token, { room: dms }), e, fakeDeps(), config);
        await e.JAM_DB.prepare('DELETE FROM registrations WHERE id = ?').bind(a.id).run();

        expect((await handleChoose(request('POST', b.token, { room: dms }), e, fakeDeps(), config)).status).toBe(200);
        expect((await status(e)).rooms[1].teams.map((team) => team.name)).toEqual(['Bravo']);
    });
});

describe('the confirmation mail', () => {
    const registrationConfig = {
        year: 2026, siteName: 'Test Jam', siteUrl: 'https://jam.example', teamSize: [1, 6], capacity: null, programs: [],
        fields: {}, notify: [], from: 'noreply@jam.example', replyTo: '', texts: {}, rooms: true,
    };
    const confirm = (id, notify = true) => new Request('https://jam.example/api/admin/registrations', {
        method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ action: 'confirm', id, notify }),
    });

    it('links a team on site to the room choice with a new link', async () => {
        const e = env();
        const deps = fakeDeps();
        const a = await register(e, 'Alpha', { status: 'pending' });

        await handleRegistrationAction(confirm(a.id), e, deps, registrationConfig);

        const text = deps.mails[0].text;
        const token = text.match(/rooms#([A-Za-z0-9_-]+)/)[1];
        expect(text).toContain(`register/edit#${token}`);
        expect((await status(e, token)).team).toMatchObject({ name: 'Alpha', reason: null });
        expect((await handleStatus(request('GET', a.token), e, deps, config)).status).toBe(404);
    });

    it('keeps the link of remote teams, of confirmations without a mail, and without the room choice', async () => {
        const e = env();
        const deps = fakeDeps();
        const remote = await register(e, 'Remote', { status: 'pending', placement: 'remote', onsite: 0 });
        const quiet = await register(e, 'Quiet', { status: 'pending' });
        const off = await register(e, 'Off', { status: 'pending' });

        await handleRegistrationAction(confirm(remote.id), e, deps, registrationConfig);
        await handleRegistrationAction(confirm(quiet.id, false), e, deps, registrationConfig);
        await handleRegistrationAction(confirm(off.id), e, deps, { ...registrationConfig, rooms: false });

        expect(deps.mails.map((mail) => mail.text.includes('/rooms#'))).toEqual([false, false]);
        for (const { token } of [remote, quiet, off]) {
            expect((await handleStatus(request('GET', token), e, deps, config)).status).toBe(200);
        }
    });
});

describe('the list of teams of the site', () => {
    const listed = {
        ...config,
        teams: [
            { name: 'Die Pixel-Piraten!', slug: 'die-pixel-piraten', people: 4 },
            { name: 'Alpha', slug: 'alpha', people: null },
            { name: 'Remote Team', slug: 'remote-team', people: 0 },
            { name: 'No Registration', slug: 'no-registration', people: 2 },
        ],
    };
    const statusOf = async (e, token) => (await handleStatus(request('GET', token), e, fakeDeps(), listed)).json();

    it('takes the teams and their people from the list, or else from their registration', async () => {
        const e = env();
        await register(e, 'Alpha', { onsite: 5 });
        await register(e, 'Die Pixel-Piraten!', { onsite: 6 });
        await register(e, 'Not Listed');

        expect((await statusOf(e)).unassigned).toEqual([
            { name: 'Alpha', slug: 'alpha', people: 5 },
            { name: 'Die Pixel-Piraten!', slug: 'die-pixel-piraten', people: 4 },
            { name: 'No Registration', slug: 'no-registration', people: 2 },
        ]);
    });

    it('counts the people of the list when a team chooses', async () => {
        const e = env();
        const pirates = await register(e, 'Die Pixel-Piraten!', { onsite: 6 });
        const dms = (await statusOf(e)).rooms.find((room) => room.name === 'DMS').id;
        const gst = (await statusOf(e)).rooms.find((room) => room.name === 'GST').id;
        const choose = (body, token) => handleChoose(request('POST', token, body), e, fakeDeps(), listed);

        expect((await choose({ team: 'no-registration', room: gst })).status).toBe(200);
        // 2 + 4 of 10 seats, and the private link finds the team in the list by its name.
        expect((await choose({ room: gst }, pirates.token)).status).toBe(200);
        expect((await statusOf(e, pirates.token)).team).toMatchObject({ slug: 'die-pixel-piraten', people: 4, room: gst, reason: null });
        expect((await choose({ team: 'remote-team', room: dms })).status).toBe(404);
        expect((await statusOf(e)).rooms[0]).toMatchObject({ taken: 6, free: 4 });
    });

    it('tells a confirmed team that is not in the list', async () => {
        const e = env();
        const { token } = await register(e, 'Not Listed');

        expect((await statusOf(e, token)).team.reason).toBe('not_listed');
    });

    it('cannot mail a team without a registration', async () => {
        const e = env();
        const deps = fakeDeps();

        expect((await handleAdminAction(admin({ action: 'link', team: 'no-registration' }), e, deps, listed)).status).toBe(409);
        expect(await (await handleAdminAction(admin({ action: 'links' }), e, deps, listed)).json()).toEqual({ mailed: 0, failed: ['Die Pixel-Piraten!', 'No Registration'] });
    });
});
