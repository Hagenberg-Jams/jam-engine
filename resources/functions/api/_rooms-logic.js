/**
 * Rooms on site: before the jam, every confirmed team on site chooses a room, so that everyone knows where to set up.
 *
 * The rooms are in the database of the registration form (`env.JAM_DB`), organisers manage them on the admin page.
 * An empty year starts with the rooms of the config. A team signs in with the private link of its registration.
 * A room holds as many teams as `max_teams` and as many people as `seats`. Only people on site count.
 * Organisers may put a team anywhere, also into a full room, and the admin page shows what is overbooked.
 */

import { findRegistration, randomToken } from './_registration-logic.js';
import { json, sendMail, sha256 } from './_shared.js';

/** Teams that take a room: confirmed, on site, with someone on site. */
const ELIGIBLE = "g.status = 'confirmed' AND g.placement = 'onsite' AND g.onsite_people > 0";

const text = (value, max) => (typeof value === 'string' ? value.trim().slice(0, max) : '');

export function isOpen(config, now) {
    return config.active && (!config.closes || now <= Date.parse(config.closes));
}

export const isEligible = (registration) => registration.status === 'confirmed' && registration.placement === 'onsite' && registration.onsite_people > 0;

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
 * The rooms of the year with their teams, and the teams without a room. Teams that no longer take a room,
 * for example because they were declined or take part remotely now, are left out of both.
 */
export async function overview(db, config, now, { organisers = false } = {}) {
    await ensureRooms(db, config, now);

    const { results: rooms } = await db.prepare('SELECT * FROM rooms WHERE year = ? ORDER BY position, name COLLATE NOCASE').bind(config.year).all();
    const { results: teams } = await db.prepare(`SELECT g.id, g.team_name, g.onsite_people, a.room_id, a.assigned_by, a.updated_at
        FROM registrations g LEFT JOIN room_assignments a ON a.registration_id = g.id
        WHERE g.year = ? AND ${ELIGIBLE} ORDER BY g.team_name COLLATE NOCASE`).bind(config.year).all();

    const view = (team) => ({
        ...(organisers ? { id: team.id, assigned_by: team.assigned_by ?? null } : {}),
        name: team.team_name,
        people: Number(team.onsite_people),
    });

    return {
        rooms: rooms.map((room) => {
            const own = teams.filter((team) => team.room_id === room.id);
            const taken = own.reduce((sum, team) => sum + Number(team.onsite_people), 0);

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
        unassigned: teams.filter((team) => team.room_id === null || !rooms.some((room) => room.id === team.room_id)).map(view),
    };
}

async function byToken(request, env) {
    const token = (request.headers.get('authorization') ?? '').replace(/^Bearer\s+/i, '');

    return token === '' ? null : findRegistration(env.JAM_DB, 'edit_token_hash', await sha256(token));
}

async function roomOf(db, registrationId) {
    const row = await db.prepare('SELECT room_id FROM room_assignments WHERE registration_id = ?').bind(registrationId).first();

    return row ? row.room_id : null;
}

/** What a team sees about itself, or why it cannot choose a room. */
async function teamView(db, registration, config) {
    if (!registration || registration.year !== config.year || ['cancelled', 'declined'].includes(registration.status)) {
        return null;
    }

    const reason = registration.status !== 'confirmed' ? 'not_confirmed' : (isEligible(registration) ? null : 'remote');

    return {
        name: registration.team_name,
        people: registration.onsite_people,
        room: reason === null ? await roomOf(db, registration.id) : null,
        reason,
    };
}

// Handlers for the public API

export async function handleStatus(request, env, deps, config) {
    if (!env.JAM_DB) {
        return json(503, { error: 'not_configured' });
    }

    const db = env.JAM_DB;
    const signedIn = (request.headers.get('authorization') ?? '') !== '';
    const team = signedIn ? await teamView(db, await byToken(request, env), config) : null;
    if (signedIn && !team) {
        return json(404, { error: 'not_found' });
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
 * statement that stores the choice, so two teams cannot take the last seats at the same time.
 */
export async function handleChoose(request, env, deps, config) {
    if (!isOpen(config, deps.now)) {
        return json(403, { error: 'closed' });
    }

    const db = env.JAM_DB;
    const registration = await byToken(request, env);
    const team = await teamView(db, registration, config);
    if (!team) {
        return json(404, { error: 'not_found' });
    }
    if (team.reason !== null) {
        return json(409, { error: team.reason });
    }

    const input = await request.json().catch(() => ({}));

    if (input.room === null) {
        await db.prepare('DELETE FROM room_assignments WHERE registration_id = ?').bind(registration.id).run();

        return json(200, { room: null });
    }

    const room = await db.prepare('SELECT * FROM rooms WHERE id = ? AND year = ?').bind(Number(input.room), config.year).first();
    if (!room) {
        return json(404, { error: 'room' });
    }

    await db.prepare(`INSERT INTO room_assignments (registration_id, room_id, assigned_by, updated_at)
        SELECT ?1, r.id, 'team', ?3 FROM rooms r
        WHERE r.id = ?2
            AND (SELECT COUNT(*) FROM room_assignments a JOIN registrations g ON g.id = a.registration_id
                WHERE a.room_id = r.id AND a.registration_id != ?1 AND ${ELIGIBLE}) < r.max_teams
            AND (SELECT COALESCE(SUM(g.onsite_people), 0) FROM room_assignments a JOIN registrations g ON g.id = a.registration_id
                WHERE a.room_id = r.id AND a.registration_id != ?1 AND ${ELIGIBLE}) + ?4 <= r.seats
        ON CONFLICT (registration_id) DO UPDATE SET room_id = excluded.room_id, assigned_by = excluded.assigned_by, updated_at = excluded.updated_at`)
        .bind(registration.id, room.id, deps.now, registration.onsite_people).run();

    if ((await roomOf(db, registration.id)) !== room.id) {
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

/** Organisers put a team into a room without the limits, or take it out with `room: null`. */
async function assign(input, db, deps, env, config) {
    const registration = await findRegistration(db, 'id', input.registration ?? '');
    if (!registration || registration.year !== config.year) {
        return json(404, { error: 'not_found' });
    }

    if (input.room === null || input.room === '') {
        await db.prepare('DELETE FROM room_assignments WHERE registration_id = ?').bind(registration.id).run();

        return json(200, { room: null });
    }

    const room = await findRoom(db, config, input.room);
    if (!room) {
        return json(404, { error: 'room' });
    }

    await db.prepare(`INSERT INTO room_assignments (registration_id, room_id, assigned_by, updated_at) VALUES (?1, ?2, 'organisers', ?3)
        ON CONFLICT (registration_id) DO UPDATE SET room_id = excluded.room_id, assigned_by = excluded.assigned_by, updated_at = excluded.updated_at`)
        .bind(registration.id, room.id, deps.now).run();

    return json(200, { room: room.id });
}

export function roomMail(registration, config, token) {
    const closes = config.closes ? new Date(config.closes).toLocaleString('en-GB', {
        weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Vienna',
    }) : 'the start of the jam';

    return {
        to: registration.contact_email,
        subject: `Choose your room: ${config.siteName} ${config.year}`,
        text: `Your team "${registration.team_name}" has ${registration.onsite_people} ${registration.onsite_people === 1 ? 'seat' : 'seats'} on site `
            + `at the ${config.siteName} ${config.year}. So that everyone knows where to set up, please choose a room for your team `
            + `until ${closes}:\n${config.siteUrl}/rooms#${token}`
            + `\n\nWith this link you can also see your registration:\n${config.siteUrl}/register/edit#${token}`
            + '\n\nKeep the link private. It replaces the link from earlier mails, which no longer works.'
            + `\n\n${config.siteName}\n${config.siteUrl}`,
    };
}

/**
 * Mails a team a new link to choose its room. Only hashes are stored, so the team needs a new one, and its old link
 * stops working. The link is only replaced when the mail went out, so a failed mail leaves the old one working.
 */
async function sendLink(registration, db, deps, env, config) {
    const token = randomToken();
    if (!(await sendMail(deps, env, config, roomMail(registration, config, token)))) {
        return false;
    }
    await db.prepare('UPDATE registrations SET edit_token_hash = ?, updated_at = ? WHERE id = ?').bind(await sha256(token), deps.now, registration.id).run();

    return true;
}

async function mailLink(input, db, deps, env, config) {
    const registration = await findRegistration(db, 'id', input.registration ?? '');
    if (!registration || registration.year !== config.year) {
        return json(404, { error: 'not_found' });
    }
    if (!isEligible(registration)) {
        return json(409, { error: 'not_eligible' });
    }

    const sent = await sendLink(registration, db, deps, env, config);

    return json(200, { mailed: sent ? 1 : 0, failed: sent ? [] : [registration.team_name] });
}

/** Mails every team on site without a room its link. */
async function mailLinks(input, db, deps, env, config) {
    const { unassigned } = await overview(db, config, deps.now, { organisers: true });
    let mailed = 0;
    const failed = [];

    for (const team of unassigned) {
        const registration = await findRegistration(db, 'id', team.id);
        if (await sendLink(registration, db, deps, env, config)) {
            mailed++;
        } else {
            failed.push(team.name);
        }
    }

    return json(200, { mailed, failed });
}
