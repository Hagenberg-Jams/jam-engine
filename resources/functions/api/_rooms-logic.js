/**
 * Rooms on site: before the jam, every team on site chooses a room, so that everyone knows where to set up.
 *
 * The rooms are in the database of the registration form (`env.JAM_DB`), organisers manage them on the admin page.
 * An empty year starts with the rooms of the config.
 * The teams are the ones of the upload page: `_data/teams/YYYY.yaml` with the people on site of each team, or without
 * the file the confirmed registrations on site. Anyone of a team chooses its team from the list, or opens the private
 * link of its registration. Choices are stored by the slug of the team name.
 * A room holds as many teams as `max_teams` and as many people as `seats`. Only people on site count.
 * Organisers may put a team anywhere, also into a full room, and the admin page shows what is overbooked.
 */

import { findRegistration, randomToken } from './_registration-logic.js';
import { json, sendMail, sha256 } from './_shared.js';

/** "Die Pixel-Piraten!" → "die-pixel-piraten", like Str::slug in the engine. */
export function slug(value) {
    return String(value ?? '').replace(/ß/g, 'ss').normalize('NFKD').replace(/[̀-ͯ]/g, '')
        .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

const text = (value, max) => (typeof value === 'string' ? value.trim().slice(0, max) : '');

export function isOpen(config, now) {
    return config.active && (!config.closes || now <= Date.parse(config.closes));
}

export const isEligible = (registration) => registration.status === 'confirmed' && registration.placement === 'onsite' && registration.onsite_people > 0;

async function confirmedRegistrations(db, config) {
    const { results } = await db.prepare("SELECT id, team_name, status, placement, onsite_people FROM registrations WHERE year = ? AND status = 'confirmed'")
        .bind(config.year).all();

    return results.map((row) => ({ ...row, onsite_people: Number(row.onsite_people) }));
}

/**
 * The teams that take a room, with their people on site: the list of the site, or else the confirmed registrations on site.
 * A team in the list without `people` takes the people on site of its registration. Teams without anyone on site are left out.
 */
export async function teams(db, config) {
    const registrations = await confirmedRegistrations(db, config);
    let list;

    if (Array.isArray(config.teams)) {
        list = config.teams.map((team) => {
            const registration = registrations.find((row) => row.team_name === team.name || slug(row.team_name) === team.slug);
            const people = Number.isInteger(team.people) ? team.people : (registration && isEligible(registration) ? registration.onsite_people : 0);

            return { name: team.name, slug: team.slug, people };
        });
    } else {
        list = registrations.filter(isEligible).map((row) => ({ name: row.team_name, slug: slug(row.team_name), people: row.onsite_people }));
    }

    const seen = new Set();

    return list.filter((team) => team.slug !== '' && team.people > 0 && !seen.has(team.slug) && seen.add(team.slug))
        .sort((a, b) => a.name.localeCompare(b.name, 'en', { sensitivity: 'base' }));
}

/** Fills a year without rooms with the rooms of the config. */
export async function ensureRooms(db, config, now) {
    const defaults = Array.isArray(config.defaults) ? config.defaults : [];
    const row = await db.prepare('SELECT COUNT(*) AS count FROM rooms WHERE year = ?').bind(config.year).first();
    if (Number(row?.count ?? 0) > 0 || defaults.length === 0) {
        return;
    }

    await db.batch(defaults.map((room, index) => db.prepare(
        'INSERT OR IGNORE INTO rooms (year, name, features, seats, max_teams, position, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
    ).bind(config.year, room.name, room.features ?? '', room.seats, room.max_teams, index + 1, now, now)));
}

/**
 * The rooms of the year with their teams, and the teams without a room. Choices of teams that are no longer in the
 * list, for example because they were declined or renamed, are left out of both.
 */
export async function overview(db, config, now, { organisers = false } = {}) {
    await ensureRooms(db, config, now);

    const { results: rooms } = await db.prepare('SELECT * FROM rooms WHERE year = ? ORDER BY position, name COLLATE NOCASE').bind(config.year).all();
    const { results: assignments } = await db.prepare('SELECT team, room_id, assigned_by FROM room_assignments WHERE year = ?').bind(config.year).all();
    const list = (await teams(db, config)).map((team) => {
        const assignment = assignments.find((row) => row.team === team.slug && rooms.some((room) => room.id === row.room_id));

        return { ...team, room: assignment?.room_id ?? null, assigned_by: assignment?.assigned_by ?? null };
    });
    const view = (team) => ({ name: team.name, slug: team.slug, people: team.people, ...(organisers ? { assigned_by: team.assigned_by } : {}) });

    return {
        rooms: rooms.map((room) => {
            const own = list.filter((team) => team.room === room.id);
            const taken = own.reduce((sum, team) => sum + team.people, 0);

            return {
                id: room.id,
                name: room.name,
                features: room.features,
                seats: Number(room.seats),
                max_teams: Number(room.max_teams),
                position: Number(room.position),
                taken,
                free: Math.max(0, Number(room.seats) - taken),
                teams: own.map(view),
            };
        }),
        unassigned: list.filter((team) => team.room === null).map(view),
    };
}

async function byToken(request, env) {
    const token = (request.headers.get('authorization') ?? '').replace(/^Bearer\s+/i, '');

    return token === '' ? null : findRegistration(env.JAM_DB, 'edit_token_hash', await sha256(token));
}

/** The team of a registration in the list: by its name, or else by the slug of its name. */
const teamOf = (list, registration) => list.find((team) => team.name === registration.team_name)
    ?? list.find((team) => team.slug === slug(registration.team_name)) ?? null;

async function roomOf(db, config, team) {
    const row = await db.prepare('SELECT room_id FROM room_assignments WHERE year = ? AND team = ?').bind(config.year, team).first();

    return row ? row.room_id : null;
}

/**
 * The team that asks, from the private link or from the list, and why it cannot choose a room.
 * Returns null for an unknown link or team.
 */
async function whoAsks(request, db, env, config, value) {
    const list = await teams(db, config);

    if ((request.headers.get('authorization') ?? '') === '') {
        const team = list.find((item) => typeof value === 'string' && item.slug === value);

        return team ? { ...team, reason: null } : null;
    }

    const registration = await byToken(request, env);
    if (!registration || registration.year !== config.year || ['cancelled', 'declined'].includes(registration.status)) {
        return null;
    }

    const team = teamOf(list, registration);
    if (team) {
        return { ...team, reason: null };
    }

    return {
        name: registration.team_name,
        slug: slug(registration.team_name),
        people: registration.onsite_people,
        reason: registration.status !== 'confirmed' ? 'not_confirmed' : (isEligible(registration) ? 'not_listed' : 'remote'),
    };
}

// Handlers for the public API

export async function handleStatus(request, env, deps, config) {
    if (!env.JAM_DB) {
        return json(503, { error: 'not_configured' });
    }

    const db = env.JAM_DB;
    let team = null;
    if ((request.headers.get('authorization') ?? '') !== '') {
        team = await whoAsks(request, db, env, config);
        if (!team) {
            return json(404, { error: 'not_found' });
        }
        team = { ...team, room: team.reason === null ? await roomOf(db, config, team.slug) : null };
    }

    return json(200, {
        year: config.year,
        open: isOpen(config, deps.now),
        closes: config.closes,
        ...(await overview(db, config, deps.now)),
        team,
    });
}

/**
 * A team chooses a room, or leaves its room with `room: null`. Whether the room has space is checked in the same
 * statement that stores the choice, so two teams cannot take the last seats at the same time. The people of the
 * teams in the list go into the statement as JSON, so choices of teams that left the list do not count.
 */
export async function handleChoose(request, env, deps, config) {
    if (!isOpen(config, deps.now)) {
        return json(403, { error: 'closed' });
    }

    const db = env.JAM_DB;
    const input = await request.json().catch(() => ({}));
    const team = await whoAsks(request, db, env, config, input.team);
    if (!team) {
        return json(404, { error: 'not_found' });
    }
    if (team.reason !== null) {
        return json(409, { error: team.reason });
    }

    if (input.room === null) {
        await db.prepare('DELETE FROM room_assignments WHERE year = ? AND team = ?').bind(config.year, team.slug).run();

        return json(200, { room: null });
    }

    const room = await findRoom(db, config, input.room);
    if (!room) {
        return json(404, { error: 'room' });
    }

    const people = JSON.stringify(Object.fromEntries((await teams(db, config)).map((item) => [item.slug, item.people])));
    const peopleOf = `json_extract(?5, '$."' || a.team || '"')`;
    await db.prepare(`INSERT INTO room_assignments (year, team, room_id, assigned_by, updated_at)
        SELECT ?1, ?2, r.id, 'team', ?4 FROM rooms r
        WHERE r.id = ?3 AND r.year = ?1
            AND (SELECT COUNT(*) FROM room_assignments a
                WHERE a.year = ?1 AND a.room_id = r.id AND a.team != ?2 AND ${peopleOf} IS NOT NULL) < r.max_teams
            AND (SELECT COALESCE(SUM(${peopleOf}), 0) FROM room_assignments a
                WHERE a.year = ?1 AND a.room_id = r.id AND a.team != ?2) + ?6 <= r.seats
        ON CONFLICT (year, team) DO UPDATE SET room_id = excluded.room_id, assigned_by = excluded.assigned_by, updated_at = excluded.updated_at`)
        .bind(config.year, team.slug, room.id, deps.now, people, team.people).run();

    if ((await roomOf(db, config, team.slug)) !== room.id) {
        return json(409, { error: 'full' });
    }

    return json(200, { room: room.id });
}

// Handlers for the admin API. The middleware has checked the Access token before.

export async function handleAdminList(env, deps, config) {
    const db = env.JAM_DB;
    const pending = await db.prepare("SELECT COUNT(*) AS count FROM registrations WHERE year = ? AND status = 'pending' AND placement = 'onsite'")
        .bind(config.year).first();

    return json(200, {
        year: config.year,
        open: isOpen(config, deps.now),
        closes: config.closes,
        source: Array.isArray(config.teams) ? 'list' : 'registrations',
        pending: Number(pending?.count ?? 0),
        ...(await overview(db, config, deps.now, { organisers: true })),
    });
}

/** Checks the fields of a room. Returns the errors and the cleaned room. */
export function validateRoom(input) {
    const room = {
        name: text(input?.name, 40),
        features: text(input?.features, 120),
        seats: Number(input?.seats),
        max_teams: Number(input?.max_teams),
        position: Number(input?.position ?? 0),
    };
    const errors = [];

    if (room.name === '') {
        errors.push('name');
    }
    if (!Number.isInteger(room.seats) || room.seats < 1 || room.seats > 1000) {
        errors.push('seats');
    }
    if (!Number.isInteger(room.max_teams) || room.max_teams < 1 || room.max_teams > 100) {
        errors.push('max_teams');
    }
    if (!Number.isInteger(room.position)) {
        errors.push('position');
    }

    return { errors, room };
}

export async function handleAdminAction(request, env, deps, config) {
    const db = env.JAM_DB;
    const input = await request.json().catch(() => ({}));
    const actions = { create: createRoom, update: updateRoom, delete: deleteRoom, assign, link: mailLink, links: mailLinks };

    if (!Object.hasOwn(actions, input.action)) {
        return json(400, { error: 'invalid_action' });
    }

    return actions[input.action](input, db, deps, env, { ...config, siteUrl: new URL(request.url).origin });
}

async function nameTaken(db, config, name, id = null) {
    const row = await db.prepare('SELECT id FROM rooms WHERE year = ? AND name = ? COLLATE NOCASE AND id IS NOT ?').bind(config.year, name, id).first();

    return row !== null;
}

async function createRoom(input, db, deps, env, config) {
    const { errors, room } = validateRoom(input.room);
    if (errors.length > 0) {
        return json(422, { error: 'validation', fields: errors });
    }
    if (await nameTaken(db, config, room.name)) {
        return json(409, { error: 'name_taken' });
    }

    // Without a position, a new room comes last.
    const last = await db.prepare('SELECT COALESCE(MAX(position), 0) AS position FROM rooms WHERE year = ?').bind(config.year).first();
    await db.prepare('INSERT INTO rooms (year, name, features, seats, max_teams, position, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        .bind(config.year, room.name, room.features, room.seats, room.max_teams, room.position || Number(last.position) + 1, deps.now, deps.now).run();

    return json(201, { created: room.name });
}

async function findRoom(db, config, id) {
    return db.prepare('SELECT * FROM rooms WHERE id = ? AND year = ?').bind(Number(id), config.year).first();
}

/** Fewer seats or teams than a room holds are allowed: the admin page shows the room as overbooked. */
async function updateRoom(input, db, deps, env, config) {
    const existing = await findRoom(db, config, input.id);
    if (!existing) {
        return json(404, { error: 'not_found' });
    }

    const { errors, room } = validateRoom({ position: existing.position, ...input.room });
    if (errors.length > 0) {
        return json(422, { error: 'validation', fields: errors });
    }
    if (await nameTaken(db, config, room.name, existing.id)) {
        return json(409, { error: 'name_taken' });
    }

    await db.prepare('UPDATE rooms SET name = ?, features = ?, seats = ?, max_teams = ?, position = ?, updated_at = ? WHERE id = ?')
        .bind(room.name, room.features, room.seats, room.max_teams, room.position, deps.now, existing.id).run();

    return json(200, { updated: existing.id });
}

/** The teams of a deleted room have no room afterwards. */
async function deleteRoom(input, db, deps, env, config) {
    const room = await findRoom(db, config, input.id);
    if (!room) {
        return json(404, { error: 'not_found' });
    }

    await db.batch([
        db.prepare('DELETE FROM room_assignments WHERE room_id = ?').bind(room.id),
        db.prepare('DELETE FROM rooms WHERE id = ?').bind(room.id),
    ]);

    return json(200, { deleted: room.id });
}

/** Organisers put a team of the list into a room without the limits, or take it out with `room: null`. */
async function assign(input, db, deps, env, config) {
    const team = (await teams(db, config)).find((item) => item.slug === input.team);
    if (!team) {
        return json(404, { error: 'not_found' });
    }

    if (input.room === null || input.room === '') {
        await db.prepare('DELETE FROM room_assignments WHERE year = ? AND team = ?').bind(config.year, team.slug).run();

        return json(200, { room: null });
    }

    const room = await findRoom(db, config, input.room);
    if (!room) {
        return json(404, { error: 'room' });
    }

    await db.prepare(`INSERT INTO room_assignments (year, team, room_id, assigned_by, updated_at) VALUES (?1, ?2, ?3, 'organisers', ?4)
        ON CONFLICT (year, team) DO UPDATE SET room_id = excluded.room_id, assigned_by = excluded.assigned_by, updated_at = excluded.updated_at`)
        .bind(config.year, team.slug, room.id, deps.now).run();

    return json(200, { room: room.id });
}

export function roomMail(registration, team, config, token) {
    const closes = config.closes ? new Date(config.closes).toLocaleString('en-GB', {
        weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Vienna',
    }) : 'the start of the jam';

    return {
        to: registration.contact_email,
        subject: `Choose your room: ${config.siteName} ${config.year}`,
        text: `Your team "${team.name}" has ${team.people} ${team.people === 1 ? 'seat' : 'seats'} on site `
            + `at the ${config.siteName} ${config.year}. So that everyone knows where to set up, please choose a room for your team `
            + `until ${closes}:\n${config.siteUrl}/rooms#${token}`
            + '\n\nAnyone of your team can also choose the team in the list on that page.'
            + `\n\nWith this link you can also see your registration:\n${config.siteUrl}/register/edit#${token}`
            + '\n\nKeep the link private. It replaces the link from earlier mails, which no longer works.'
            + `\n\n${config.siteName}\n${config.siteUrl}`,
    };
}

/**
 * Mails the contact of a team a new link to choose its room. Only hashes are stored, so the team needs a new one, and
 * its old link stops working. The link is only replaced when the mail went out, so a failed mail leaves the old one working.
 */
async function sendLink(registration, team, db, deps, env, config) {
    const token = randomToken();
    if (!(await sendMail(deps, env, config, roomMail(registration, team, config, token)))) {
        return false;
    }
    await db.prepare('UPDATE registrations SET edit_token_hash = ?, updated_at = ? WHERE id = ?').bind(await sha256(token), deps.now, registration.id).run();

    return true;
}

/** The registration of a team in the list, to mail its contact. */
async function registrationOf(db, config, team) {
    const row = (await confirmedRegistrations(db, config)).find((item) => item.team_name === team.name)
        ?? (await confirmedRegistrations(db, config)).find((item) => slug(item.team_name) === team.slug);

    return row ? findRegistration(db, 'id', row.id) : null;
}

async function mailLink(input, db, deps, env, config) {
    const team = (await teams(db, config)).find((item) => item.slug === input.team);
    if (!team) {
        return json(404, { error: 'not_found' });
    }
    const registration = await registrationOf(db, config, team);
    if (!registration) {
        return json(409, { error: 'no_registration' });
    }

    const sent = await sendLink(registration, team, db, deps, env, config);

    return json(200, { mailed: sent ? 1 : 0, failed: sent ? [] : [team.name] });
}

/** Mails every team without a room its link. Teams without a confirmed registration are skipped. */
async function mailLinks(input, db, deps, env, config) {
    const { unassigned } = await overview(db, config, deps.now);
    let mailed = 0;
    const failed = [];

    for (const team of unassigned) {
        const registration = await registrationOf(db, config, team);
        if (registration && (await sendLink(registration, team, db, deps, env, config))) {
            mailed++;
        } else {
            failed.push(team.name);
        }
    }

    return json(200, { mailed, failed });
}
