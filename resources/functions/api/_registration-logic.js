/**
 * Registration for a jam: validation, seat assignment, storage in D1 and the mails that go with it.
 *
 * The handlers take their dependencies as arguments, so that tests can run them without Cloudflare:
 * `env.JAM_DB` is the D1 database, `deps.fetch` sends HTTP requests and `deps.now` is the time in milliseconds.
 */

import { forRequest, json, sendMail, sha256, verifyTurnstile } from './_shared.js';

export { forRequest, json, sendMail, sha256 };

const WISHES = ['onsite_only', 'onsite_preferred', 'remote'];
const PLACEMENTS = ['onsite', 'remote', 'waitlist'];
const MAX_PER_HOUR = 5;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const text =(value, max) => (typeof value === 'string' ? value.trim().slice(0, max) : '');

export function randomToken() {
    const bytes = crypto.getRandomValues(new Uint8Array(32));

    return btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

export function isOpen(config, now) {
    return config.active && (!config.deadline || now <= Date.parse(config.deadline));
}

/**
 * Checks and cleans the submitted form. Returns the data to store, or a list of errors for the form.
 * Organisers who add a registration from an earlier form may leave out the programme of a person.
 */
export function validate(input, config, { organisers = false } = {}) {
    const errors = [];
    const fields = config.fields;
    const data = {
        team_name: text(input.team_name, 80),
        contact_email: text(input.contact_email, 200).toLowerCase(),
        programs: [],
        wish: fields.participation ? input.wish : 'onsite_preferred',
        comment: fields.comment ? text(input.comment, 2000) : '',
        members: [],
    };

    if (data.team_name === '') {
        errors.push('team_name');
    }

    if (!EMAIL.test(data.contact_email)) {
        errors.push('contact_email');
    }

    if (!WISHES.includes(data.wish)) {
        errors.push('wish');
    }

    const members = Array.isArray(input.members) ? input.members : [];
    members.forEach((member, index) => {
        const entry = {
            real_name: text(member?.real_name, 100),
            nickname: text(member?.nickname, 60),
            show_as: member?.show_as === 'nick' ? 'nick' : 'real',
            discord: fields.discord ? text(member?.discord, 40) : '',
            program: fields.programs && config.programs.includes(member?.program) ? member.program : '',
            remote: member?.remote === true || data.wish === 'remote',
        };

        // Empty rows from the form are skipped, half-filled ones are errors.
        if (entry.real_name === '' && entry.nickname === '' && entry.discord === '' && member?.remote !== true) {
            return;
        }

        if (entry.real_name === '') {
            errors.push(`members.${index}.real_name`);
        }

        if (entry.show_as === 'nick' && entry.nickname === '') {
            errors.push(`members.${index}.nickname`);
        }

        if (fields.programs && config.programs.length > 0 && entry.program === '' && !organisers) {
            errors.push(`members.${index}.program`);
        }

        data.members.push(entry);
    });

    data.onsite = data.members.filter((member) => !member.remote).length;
    // The programmes of the whole team, in the order of the config, for the overview in the admin page.
    data.programs = config.programs.filter((program) => data.members.some((member) => member.program === program));

    const [min, max] = config.teamSize;
    if (data.members.length < min || data.members.length > max) {
        errors.push('members');
    }

    if (input.consent_privacy !== true) {
        errors.push('consent_privacy');
    }

    if (input.consent_names !== true) {
        errors.push('consent_names');
    }

    return { errors, data };
}

/**
 * The SQL expression that decides where a team goes: from its people on site, the seats left, and its wish
 * for the case that there are not enough seats.
 * Parameters: ?1 wish, ?2 people on site, ?3 capacity (or null), ?4 year, ?5 id of the registration to leave out.
 */
const PLACEMENT_SQL = `CASE
    WHEN ?2 = 0 THEN 'remote'
    WHEN ?3 IS NULL THEN 'onsite'
    WHEN COALESCE((SELECT SUM(onsite_people) FROM registrations
        WHERE year = ?4 AND id != ?5 AND placement = 'onsite' AND status IN ('pending', 'confirmed')), 0) + ?2 <= ?3 THEN 'onsite'
    WHEN ?1 = 'onsite_only' THEN 'waitlist'
    ELSE 'remote'
END`;

function memberStatements(db, id, members) {
    return members.map((member, position) =>
        db.prepare('INSERT INTO members (registration_id, position, real_name, nickname, show_as, discord, program, remote) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            .bind(id, position, member.real_name, member.nickname, member.show_as, member.discord, member.program, member.remote ? 1 : 0),
    );
}

export async function seatsTaken(db, year) {
    const row = await db.prepare(
        "SELECT COALESCE(SUM(onsite_people), 0) AS taken FROM registrations WHERE year = ? AND placement = 'onsite' AND status IN ('pending', 'confirmed')",
    ).bind(year).first();

    return Number(row?.taken ?? 0);
}

export async function findRegistration(db, where, value) {
    const registration = await db.prepare(`SELECT * FROM registrations WHERE ${where} = ?`).bind(value).first();

    if (!registration) {
        return null;
    }

    const { results } = await db.prepare('SELECT * FROM members WHERE registration_id = ? ORDER BY position').bind(registration.id).all();

    return {
        ...registration,
        programs: JSON.parse(registration.programs),
        members: results.map((member) => ({ ...member, remote: Number(member.remote) === 1 })),
    };
}

/** What a team sees about itself: everything except internal fields. */
export function publicView(registration) {
    const { edit_token_hash, ip_hash, purge_after, ...rest } = registration;

    return { ...rest, members: registration.members.map(({ registration_id, ...member }) => member) };
}

export function displayName(member) {
    return member.show_as === 'nick' && member.nickname !== '' ? member.nickname : member.real_name;
}

// Mails

const PLACEMENT_TEXT = {
    onsite: 'Your team has seats on site for everyone who takes part on site.',
    remote: 'Your team takes part remotely.',
    waitlist: 'You are on the waiting list for a seat on site. We let you know as soon as one becomes free.',
};

function teamSummary(registration, config) {
    const lines = [`Team: ${registration.team_name}`, 'Members:'];

    registration.members.forEach((member) => {
        const shown = displayName(member) === member.real_name ? '' : ` (shown as ${member.nickname})`;
        const discord = config.fields.discord && member.discord ? `, Discord: ${member.discord}` : '';
        const program = member.program ? `, ${member.program}` : '';
        lines.push(`- ${member.real_name}${shown}${program}${discord}${member.remote ? ', remote' : ''}`);
    });

    return lines.join('\n');
}

export function teamMail(event, registration, config, token) {
    const editLink = token ? `\n\nTo change or cancel your registration, use this link. Keep it private:\n${config.siteUrl}/register/edit#${token}` : '';
    const texts = config.texts;
    const subjects = {
        received: `Registration received: ${config.siteName} ${config.year}`,
        confirmed: `Registration confirmed: ${config.siteName} ${config.year}`,
        declined: `Registration declined: ${config.siteName} ${config.year}`,
        placement: `Your participation: ${config.siteName} ${config.year}`,
        cancelled: `Registration cancelled: ${config.siteName} ${config.year}`,
        added: `Please check your registration: ${config.siteName} ${config.year}`,
        merged: `Your teams are merged: ${config.siteName} ${config.year}`,
        merged_info: `Your teams are merged: ${config.siteName} ${config.year}`,
        address: `Please check your registration: ${config.siteName} ${config.year}`,
        edited: `Your registration has changed: ${config.siteName} ${config.year}`,
    };
    const confirmation = registration.status === 'confirmed' ? ' Your registration is confirmed.' : ' We will confirm your registration soon.';
    const checkLink = 'Please check the details below. With the link at the end of this mail, you can see your registration, '
        + 'change it while the registration is open, or cancel it.';
    const bodies = {
        received: `Thank you for registering for the ${config.siteName} ${config.year}. We will confirm your registration soon.\n\n${PLACEMENT_TEXT[registration.placement]}`,
        confirmed: `Your registration for the ${config.siteName} ${config.year} is confirmed. ${PLACEMENT_TEXT[registration.placement]}${texts.confirmed ? `\n\n${texts.confirmed}` : ''}`
            + (config.rooms && token ? `\n\nSo that everyone knows where to set up, please choose a room for your team before the jam starts:\n${config.siteUrl}/rooms#${token}`
                + '\n\nThe links in this mail replace the link from your first mail, which no longer works.' : ''),
        declined: `Unfortunately, we cannot accept your registration for the ${config.siteName} ${config.year}.${texts.declined ? `\n\n${texts.declined}` : ''}`,
        placement: `Your participation in the ${config.siteName} ${config.year} has changed. ${PLACEMENT_TEXT[registration.placement]}`,
        cancelled: `Your registration for the ${config.siteName} ${config.year} is cancelled. If this was a mistake, please reply to this mail.`,
        added: `The organisers of the ${config.siteName} ${config.year} have moved your registration to the registration on our website. `
            + `Please check the details below. With the link at the end of this mail, you can correct them, choose for each person whether `
            + `the real name or a nickname appears on the website, or cancel the registration.\n\n${PLACEMENT_TEXT[registration.placement]}`
            + (registration.status === 'confirmed' ? ' Your registration is confirmed.' : '')
            + `\n\nHow we handle your data: ${config.siteUrl}/imprint#registration`,
        merged: `The organisers of the ${config.siteName} ${config.year} have merged two registrations into one, for the team "${registration.team_name}". `
            + `${checkLink}\n\n${PLACEMENT_TEXT[registration.placement]}${confirmation}`,
        merged_info: `The organisers of the ${config.siteName} ${config.year} have merged your registration with another one, `
            + `for the team "${registration.team_name}". From now on, ${registration.contact_email} manages the registration and has received the link to change it.`
            + `\n\n${PLACEMENT_TEXT[registration.placement]}${confirmation}`,
        edited: `The organisers of the ${config.siteName} ${config.year} have changed your registration. Please check the details below, `
            + `and reply to this mail if something is wrong.\n\n${PLACEMENT_TEXT[registration.placement]}${confirmation}`,
        address: `The organisers of the ${config.siteName} ${config.year} have changed the contact address of your registration to this address. `
            + `${checkLink}\n\n${PLACEMENT_TEXT[registration.placement]}${confirmation}`,
    };

    return {
        to: registration.contact_email,
        subject: subjects[event],
        text: `${bodies[event]}\n\n${teamSummary(registration, config)}${['declined', 'cancelled', 'merged_info'].includes(event) ? '' : editLink}\n\n${config.siteName}\n${config.siteUrl}`,
    };
}

export function organiserMail(event, registration, config) {
    const verbs = { created: 'New registration', updated: 'Registration changed', cancelled: 'Registration cancelled' };

    return {
        to: config.notify,
        subject: `${verbs[event]}: ${registration.team_name} (${registration.people} people, ${registration.onsite_people} on site, ${registration.placement})`,
        text: `${verbs[event]} for the ${config.siteName} ${config.year}.\n\n${teamSummary(registration, config)}\nContact: ${registration.contact_email}\nPlacement: ${registration.placement}\n\nManage registrations: ${config.siteUrl}/admin/registrations`,
    };
}

// Handlers for the public API

export async function handleStatus(env, deps, config) {
    const taken = config.capacity === null ? 0 : await seatsTaken(env.JAM_DB, config.year);

    return json(200, {
        open: isOpen(config, deps.now),
        deadline: config.deadline,
        capacity: config.capacity,
        seats_left: config.capacity === null ? null : Math.max(0, config.capacity - taken),
    });
}

export async function handleCreate(request, env, deps, config) {
    config = forRequest(request, config);
    if (!isOpen(config, deps.now)) {
        return json(403, { error: 'closed' });
    }

    const input = await request.json().catch(() => null);
    if (!input || typeof input !== 'object') {
        return json(400, { error: 'invalid' });
    }

    // Bots fill in the hidden field. They get the same answer as people, so they learn nothing.
    if (input.website) {
        return json(201, { placement: 'remote' });
    }

    const ip = request.headers.get('cf-connecting-ip') ?? '';
    if (!(await verifyTurnstile(deps, env, input.turnstile, ip))) {
        return json(400, { error: 'turnstile' });
    }

    const { errors, data } = validate(input, config);
    if (errors.length > 0) {
        return json(422, { error: 'validation', fields: errors });
    }

    const db = env.JAM_DB;
    const ipHash = await sha256(`${config.year}:${ip}`);
    const recent = await db.prepare('SELECT COUNT(*) AS count FROM registrations WHERE ip_hash = ? AND created_at > ?')
        .bind(ipHash, deps.now - 3600000).first();
    if (Number(recent?.count ?? 0) >= MAX_PER_HOUR) {
        return json(429, { error: 'too_many' });
    }

    const { registration, token } = await insertRegistration(db, data, config, deps, ipHash, 'pending');
    await sendMail(deps, env, config, teamMail('received', registration, config, token));
    await sendMail(deps, env, config, organiserMail('created', registration, config));

    return json(201, { placement: registration.placement });
}

/** Stores a new registration and decides its placement in the same statement, so seats cannot be given out twice. */
async function insertRegistration(db, data, config, deps, ipHash, status) {
    const id = crypto.randomUUID();
    const token = randomToken();

    await db.batch([
        db.prepare(`INSERT INTO registrations (id, year, team_name, contact_email, programs, wish, placement, people, onsite_people,
                comment, edit_token_hash, ip_hash, consent_at, created_at, updated_at, purge_after, status)
            SELECT ?5, ?4, ?6, ?7, ?8, ?1, ${PLACEMENT_SQL}, ?14, ?2, ?9, ?10, ?11, ?12, ?12, ?12, ?13, ?15`)
            .bind(data.wish, data.onsite, config.capacity, config.year, id, data.team_name, data.contact_email,
                JSON.stringify(data.programs), data.comment, await sha256(token), ipHash, deps.now, Date.parse(config.purgeAfter),
                data.members.length, status),
        ...memberStatements(db, id, data.members),
    ]);

    return { registration: await findRegistration(db, 'id', id), token };
}

async function byToken(request, env) {
    const token = (request.headers.get('authorization') ?? '').replace(/^Bearer\s+/i, '');

    return token === '' ? null : findRegistration(env.JAM_DB, 'edit_token_hash', await sha256(token));
}

export async function handleSelf(request, env, deps, config) {
    config = forRequest(request, config);
    const registration = await byToken(request, env);
    if (!registration || registration.status === 'cancelled') {
        return json(404, { error: 'not_found' });
    }

    if (request.method === 'GET') {
        return json(200, { registration: publicView(registration), open: isOpen(config, deps.now) });
    }

    const db = env.JAM_DB;

    if (request.method === 'DELETE') {
        await db.prepare("UPDATE registrations SET status = 'cancelled', updated_at = ? WHERE id = ?")
            .bind(deps.now, registration.id).run();
        const cancelled = { ...registration, status: 'cancelled' };
        await sendMail(deps, env, config, teamMail('cancelled', cancelled, config));
        await sendMail(deps, env, config, organiserMail('cancelled', cancelled, config));

        return json(200, { status: 'cancelled' });
    }

    if (!isOpen(config, deps.now)) {
        return json(403, { error: 'closed' });
    }

    const input = await request.json().catch(() => null);
    const { errors, data } = validate({ ...input, consent_privacy: true, consent_names: true }, config);
    if (!input || errors.length > 0) {
        return json(422, { error: 'validation', fields: errors });
    }

    const updated = await updateRegistration(db, registration, data, config, deps);
    await sendMail(deps, env, config, organiserMail('updated', updated, config));

    return json(200, { registration: publicView(updated) });
}

/** Stores the changed team. It keeps its seats on site as long as it does not bring more people. Otherwise the seats are checked again. */
async function updateRegistration(db, registration, data, config, deps) {
    const keepSeat = registration.placement === 'onsite' && data.onsite > 0 && data.onsite <= registration.onsite_people;
    const placement = keepSeat ? "'onsite'" : PLACEMENT_SQL;

    await db.batch([
        db.prepare(`UPDATE registrations SET team_name = ?6, contact_email = ?7, programs = ?8, wish = ?1, people = ?11,
                onsite_people = ?2, comment = ?9, placement = ${placement}, updated_at = ?10 WHERE id = ?5`)
            .bind(data.wish, data.onsite, config.capacity, config.year, registration.id, data.team_name, data.contact_email,
                JSON.stringify(data.programs), data.comment, deps.now, data.members.length),
        db.prepare('DELETE FROM members WHERE registration_id = ?').bind(registration.id),
        ...memberStatements(db, registration.id, data.members),
    ]);

    return findRegistration(db, 'id', registration.id);
}

// Handlers for the admin API. The caller has checked the Access token before.

export async function handleAdminList(env, config) {
    const db = env.JAM_DB;
    const { results } = await db.prepare('SELECT id FROM registrations WHERE year = ? ORDER BY created_at').bind(config.year).all();
    const registrations = await Promise.all(results.map((row) => findRegistration(db, 'id', row.id)));

    const warnings = findWarnings(registrations);

    return json(200, {
        year: config.year,
        capacity: config.capacity,
        seats_taken: await seatsTaken(db, config.year),
        registrations: registrations.map((registration) => ({ ...publicView(registration), warnings: warnings.get(registration.id) ?? [] })),
    });
}

// Checks for the admin page: duplicates and contact addresses that may not work

const fold = (value) => String(value ?? '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
    .replace(/[^\p{L}\p{N}]+/gu, ' ').trim();

/** A name that ignores case, accents and the order of the words, so that "Haas Lorenz" is "Lorenz Haas". */
export const nameKey = (name) => fold(name).split(' ').filter(Boolean).sort().join(' ');

const discordKey = (discord) => String(discord ?? '').trim().toLowerCase().replace(/^@/, '');

/** Whether two people are the same: the same real name or the same Discord name. */
export function samePerson(a, b) {
    const name = nameKey(a.real_name);
    const discord = discordKey(a.discord);

    return (name !== '' && name === nameKey(b.real_name)) || (discord !== '' && discord === discordKey(b.discord));
}

/** A weaker hint than `samePerson`: the nickname of one is the name or nickname of the other. */
const nicknameMatches = (a, b) => nameKey(a.nickname) !== '' && [nameKey(b.real_name), nameKey(b.nickname)].includes(nameKey(a.nickname));

const describe = (member) => (member.nickname ? `${member.real_name} (${member.nickname})` : member.real_name);

/** Common mail providers, to find typos in addresses that only one team uses. */
const KNOWN_DOMAINS = ['gmail.com', 'googlemail.com', 'gmx.at', 'gmx.net', 'gmx.de', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com',
    'icloud.com', 'me.com', 'proton.me', 'protonmail.com', 'web.de', 'aon.at', 'a1.net'];

function distance(a, b) {
    let previous = Array.from({ length: b.length + 1 }, (_, i) => i);
    for (let i = 1; i <= a.length; i++) {
        const current = [i];
        for (let j = 1; j <= b.length; j++) {
            current[j] = Math.min(previous[j] + 1, current[j - 1] + 1, previous[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        }
        previous = current;
    }

    return previous[b.length];
}

/**
 * Hints for the organisers, by registration id: the same team name or contact address twice, people who appear in
 * more than one team, and addresses whose domain looks like a typo of a common one or of one that other teams use.
 * Declined and cancelled registrations are left out.
 */
export function findWarnings(registrations) {
    const active = registrations.filter((registration) => !['declined', 'cancelled'].includes(registration.status));
    const warnings = new Map(active.map((registration) => [registration.id, []]));
    const add = (registration, kind, text) => warnings.get(registration.id).push({ kind, text });
    const domainOf = (registration) => registration.contact_email.split('@').pop();
    const domainCount = new Map();
    active.forEach((registration) => domainCount.set(domainOf(registration), (domainCount.get(domainOf(registration)) ?? 0) + 1));

    active.forEach((registration, index) => {
        active.forEach((other, otherIndex) => {
            if (other === registration) {
                return;
            }
            if (fold(other.team_name) === fold(registration.team_name)) {
                add(registration, 'duplicate', `Same team name as ${otherIndex < index ? 'an earlier' : 'a later'} registration.`);
            }
            if (other.contact_email === registration.contact_email) {
                add(registration, 'duplicate', `Same contact address as "${other.team_name}".`);
            }

            registration.members.forEach((member) => {
                other.members.forEach((person) => {
                    if (samePerson(member, person)) {
                        add(registration, 'person', `${member.real_name} is also in "${other.team_name}".`);
                    } else if (nicknameMatches(member, person) || nicknameMatches(person, member)) {
                        add(registration, 'person', `${describe(member)} may be ${describe(person)} in "${other.team_name}".`);
                    }
                });
            });
        });

        // A domain that several teams use is probably right, so only rare ones are compared.
        const domain = domainOf(registration);
        const common = [...KNOWN_DOMAINS, ...[...domainCount].filter(([name, count]) => name !== domain && count >= 2).map(([name]) => name)];
        if (!common.includes(domain) && (domainCount.get(domain) ?? 0) < 2) {
            const near = common.find((name) => distance(name, domain) <= 2);
            if (near) {
                add(registration, 'email', `Check the contact address: did the team mean @${near}?`);
            }
        }
        if (/\.(con|cmo|ocm|cpm|comm|coom)$/.test(domain)) {
            add(registration, 'email', 'Check the contact address: the domain ends unusually.');
        }
    });

    return warnings;
}

export async function handleAdminAction(request, env, deps, config) {
    config = forRequest(request, config);
    const input = await request.json().catch(() => ({}));
    const db = env.JAM_DB;

    // Registrations from an earlier form. The team gets the link to check them and to choose the names shown.
    if (input.action === 'create') {
        const added = input.registration && typeof input.registration === 'object' ? input.registration : {};
        const programs = resolvePrograms(Array.isArray(added.members) ? added.members : [], config);
        const { errors, data } = validate({ ...added, members: programs.members, consent_privacy: true, consent_names: true }, config, { organisers: true });
        if (errors.length > 0 || programs.errors.length > 0) {
            return json(422, { error: 'validation', fields: [...errors, ...programs.errors] });
        }

        const status = input.status === 'pending' ? 'pending' : 'confirmed';
        const { registration, token } = await insertRegistration(db, data, config, deps, 'organisers', status);
        const mailed = input.notify === false ? false : await sendMail(deps, env, config, teamMail('added', registration, config, token));

        return json(201, { registration: publicView(registration), mailed });
    }
    const registration = await findRegistration(db, 'id', input.id ?? '');

    if (!registration || registration.year !== config.year) {
        return json(404, { error: 'not_found' });
    }

    if (input.action === 'delete') {
        // A team must hear about it first, through the mail for a declined registration or its own cancellation.
        if (!['declined', 'cancelled'].includes(registration.status)) {
            return json(409, { error: 'not_declined' });
        }

        await db.batch([
            db.prepare('DELETE FROM members WHERE registration_id = ?').bind(registration.id),
            db.prepare('DELETE FROM registrations WHERE id = ?').bind(registration.id),
        ]);

        return json(200, { deleted: true });
    }

    const corrections = { edit: editTeam, email: changeEmail, merge };
    if (Object.hasOwn(corrections, input.action)) {
        if (['declined', 'cancelled'].includes(registration.status)) {
            return json(409, { error: 'not_active' });
        }

        return corrections[input.action](input, registration, db, deps, env, config);
    }

    const changes = {
        confirm: { status: 'confirmed', mail: 'confirmed' },
        decline: { status: 'declined', mail: 'declined' },
        place: { placement: input.placement, mail: 'placement' },
    }[input.action];

    if (!changes || (changes.placement !== undefined && !PLACEMENTS.includes(changes.placement))) {
        return json(400, { error: 'invalid_action' });
    }

    const status = changes.status ?? registration.status;
    const placement = changes.placement ?? registration.placement;
    await db.prepare('UPDATE registrations SET status = ?, placement = ?, updated_at = ? WHERE id = ?')
        .bind(status, placement, deps.now, registration.id).run();

    const updated = { ...registration, status, placement };
    // With the room choice, a confirmed team on site gets a new private link for it. Only hashes are stored, so the
    // link is new, and it replaces the old one only when the mail went out.
    const token = config.rooms && input.notify !== false && changes.mail === 'confirmed' && placement === 'onsite' && registration.onsite_people > 0
        ? randomToken() : undefined;
    const mailed = input.notify === false ? false : await sendMail(deps, env, config, teamMail(changes.mail, updated, config, token));
    if (mailed && token) {
        await db.prepare('UPDATE registrations SET edit_token_hash = ? WHERE id = ?').bind(await sha256(token), registration.id).run();
    }

    return json(200, { registration: publicView(updated), mailed });
}

/** The code in the parentheses at the end of a programme, for example "MTD.ba", or else the whole programme. */
export const programCode = (program) => (/\(([^()]+)\)\s*$/.exec(program)?.[1] ?? program).trim();

/**
 * Organisers may write a programme as in the config or as its code, in any case. Returns the members with the
 * programme as in the config, and an error for each programme that is not in the config.
 */
export function resolvePrograms(members, config) {
    const errors = [];
    const resolved = members.map((member, index) => {
        const value = text(member?.program, 120).toLowerCase();
        if (value === '') {
            return { ...member, program: '' };
        }

        const program = config.programs.find((candidate) => candidate.toLowerCase() === value || programCode(candidate).toLowerCase() === value);
        if (!program) {
            errors.push(`members.${index}.program`);
        }

        return { ...member, program: program ?? '' };
    });

    return { members: resolved, errors };
}

/**
 * Changes the team name and the people, also after the deadline, for example when someone leaves a team.
 * A person found by real name or Discord name keeps the choice of the name shown while the nickname stays the same,
 * and the programme unless a new one is given.
 * Contact, wish, comment, status and the link stay as they are.
 */
async function editTeam(input, registration, db, deps, env, config) {
    const changes = input.registration && typeof input.registration === 'object' ? input.registration : {};
    const programs = resolvePrograms(Array.isArray(changes.members) ? changes.members : [], config);
    // A person is recognised by the real name or the Discord name, so that adding a last name keeps the rest.
    const members = programs.members.map((member) => {
        const before = registration.members.find((person) => samePerson(person, { real_name: member?.real_name, discord: text(member?.discord, 40) })) ?? null;
        const nickname = text(member?.nickname, 60);
        const sameNickname = before !== null && nickname === before.nickname;

        return {
            ...member,
            program: member?.program || before?.program || '',
            show_as: member?.show_as ?? (sameNickname ? before.show_as : (nickname ? 'nick' : 'real')),
        };
    });
    const { errors, data } = validate({
        team_name: changes.team_name,
        contact_email: registration.contact_email,
        wish: registration.wish,
        comment: registration.comment,
        members,
        consent_privacy: true,
        consent_names: true,
    }, config, { organisers: true });
    if (errors.length > 0 || programs.errors.length > 0) {
        return json(422, { error: 'validation', fields: [...errors, ...programs.errors] });
    }

    const updated = await updateRegistration(db, registration, data, config, deps);
    const mailed = input.notify === false ? false : await sendMail(deps, env, config, teamMail('edited', updated, config));

    return json(200, { registration: publicView(updated), mailed });
}

/**
 * Corrects the contact address. With a mail, the team gets a new link to its registration there, because the old one
 * went to the old address and only its hash is stored.
 */
async function changeEmail(input, registration, db, deps, env, config) {
    const contact = text(input.contact_email, 200).toLowerCase();
    if (!EMAIL.test(contact)) {
        return json(422, { error: 'validation', fields: ['contact_email'] });
    }

    const notify = input.notify !== false;
    const token = notify ? randomToken() : null;
    await db.prepare('UPDATE registrations SET contact_email = ?, edit_token_hash = ?, updated_at = ? WHERE id = ?')
        .bind(contact, token ? await sha256(token) : registration.edit_token_hash, deps.now, registration.id).run();

    const updated = await findRegistration(db, 'id', registration.id);
    const mailed = notify ? await sendMail(deps, env, config, teamMail('address', updated, config, token)) : false;

    return json(200, { registration: publicView(updated), mailed });
}

/**
 * Merges the registration `registration` into the registration `input.into`, for duplicates and for teams that join.
 * The target keeps its place in the order of registration. People who are in both are kept once, from the target.
 * The merged team keeps its seats on site as long as it needs no more than both teams had. Otherwise they are checked again.
 */
async function merge(input, source, db, deps, env, config) {
    const target = await findRegistration(db, 'id', input.into ?? '');
    if (!target || target.year !== config.year || target.id === source.id) {
        return json(404, { error: 'not_found' });
    }
    if (['declined', 'cancelled'].includes(target.status)) {
        return json(409, { error: 'not_active' });
    }

    const members = [...target.members];
    source.members.forEach((member) => {
        if (!members.some((person) => samePerson(person, member))) {
            members.push(member);
        }
    });
    if (members.length > config.teamSize[1]) {
        return json(422, { error: 'too_many_people', people: members.length, max: config.teamSize[1] });
    }

    const teamName = text(input.team_name, 80) || target.team_name;
    const contact = [target.contact_email, source.contact_email].includes(input.contact_email) ? input.contact_email : target.contact_email;
    const onsite = members.filter((member) => !member.remote).length;
    const held = [target, source].filter((registration) => registration.placement === 'onsite').reduce((sum, registration) => sum + registration.onsite_people, 0);
    const placement = onsite > 0 && onsite <= held ? "'onsite'" : PLACEMENT_SQL;
    const wish = [target.wish, source.wish].find((value) => value !== 'remote') ?? 'remote';
    const status = [target.status, source.status].includes('confirmed') ? 'confirmed' : target.status;
    const programs = config.programs.filter((program) => members.some((member) => member.program === program));
    const comment = [target.comment, source.comment].filter(Boolean).join('\n\n').slice(0, 2000);
    const notify = input.notify !== false;
    const token = notify ? randomToken() : null;

    // The source goes first, so that its seats are free when the placement of the merged team is checked.
    await db.batch([
        db.prepare('DELETE FROM members WHERE registration_id = ?').bind(source.id),
        db.prepare('DELETE FROM registrations WHERE id = ?').bind(source.id),
        db.prepare(`UPDATE registrations SET team_name = ?6, contact_email = ?7, programs = ?8, wish = ?1, people = ?11, onsite_people = ?2,
                comment = ?9, placement = ${placement}, status = ?12, edit_token_hash = ?13, updated_at = ?10 WHERE id = ?5`)
            .bind(wish, onsite, config.capacity, config.year, target.id, teamName, contact, JSON.stringify(programs), comment, deps.now,
                members.length, status, token ? await sha256(token) : target.edit_token_hash),
        db.prepare('DELETE FROM members WHERE registration_id = ?').bind(target.id),
        ...memberStatements(db, target.id, members),
    ]);

    const merged = await findRegistration(db, 'id', target.id);
    let mailed = false;
    if (notify) {
        mailed = await sendMail(deps, env, config, teamMail('merged', merged, config, token));
        // The other contacts hear who manages the registration now.
        for (const address of new Set([target.contact_email, source.contact_email])) {
            if (address !== merged.contact_email) {
                await sendMail(deps, env, config, { ...teamMail('merged_info', merged, config), to: address });
            }
        }
    }

    return json(200, { registration: publicView(merged), mailed });
}

const csvCell =(value) => `"${String(value ?? '').replace(/"/g, '""')}"`;

/**
 * `people` lists every person with real name for the organisers, for example for the security service.
 * `teams` only holds team names and the names people chose to show, for `jam:add-project`.
 */
export async function handleAdminExport(url, env, config) {
    const db = env.JAM_DB;
    const { results } = await db.prepare("SELECT id FROM registrations WHERE year = ? AND status != 'cancelled' ORDER BY created_at")
        .bind(config.year).all();
    const registrations = await Promise.all(results.map((row) => findRegistration(db, 'id', row.id)));
    const format = url.searchParams.get('format');

    if (format === 'teams') {
        const teams = registrations.filter((registration) => registration.status === 'confirmed').map((registration) => ({
            name: registration.team_name,
            members: registration.members.map(displayName),
        }));

        return new Response(JSON.stringify({ year: config.year, teams }, null, 2) + '\n', {
            headers: { 'content-type': 'application/json', 'cache-control': 'no-store', 'content-disposition': `attachment; filename="teams-${config.year}.json"` },
        });
    }

    const placement = url.searchParams.get('placement');
    const rows = [['Team', 'Status', 'Placement', 'Real name', 'Shown as', 'Remote', 'Programme', 'Discord', 'Contact'].map(csvCell).join(',')];
    registrations.filter((registration) => !placement || registration.placement === placement).forEach((registration) => {
        // The list of people on site leaves out the ones who take part remotely.
        registration.members.filter((member) => placement !== 'onsite' || !member.remote).forEach((member) => {
            rows.push([registration.team_name, registration.status, registration.placement, member.real_name, displayName(member),
                member.remote ? 'yes' : 'no', member.program ?? '', member.discord, registration.contact_email].map(csvCell).join(','));
        });
    });

    return new Response('﻿' + rows.join('\r\n') + '\r\n', {
        headers: { 'content-type': 'text/csv; charset=utf-8', 'cache-control': 'no-store',
            'content-disposition': `attachment; filename="registrations-${config.year}.csv"` },
    });
}
