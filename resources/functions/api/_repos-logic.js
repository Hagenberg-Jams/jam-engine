/**
 * Team repositories: a team requests a private repository on GitHub at /repo, made from the template of its engine
 * in the organisation of the site. Like GitHub Classroom did, each team also gets a team in the organisation, named
 * like its repository, with admin rights on it. The people the team names become maintainers of that team: who is not
 * in the organisation yet gets an invitation by GitHub, and joins the team on accepting it.
 *
 * - The shared code (secret JAM_REPO_CODE) keeps out people who do not take part. It does not stop one team from
 *   choosing another, so every request mails the contact of the chosen team, and organisers can move or release a
 *   repository at /admin/repos.
 * - Each team gets one repository. Requests are stored in the database of the registration form (`env.JAM_DB`).
 *   A request claims the team in the database before it calls GitHub, so two requests at the same time make one repository.
 * - GitHub is called with the secret JAM_GITHUB_TOKEN: a fine-grained token of an owner of the organisation, with the
 *   repository permissions Administration (read and write) and Contents (read), and the organisation permission
 *   Members (read and write).
 */

import { json, sendMail, sha256 } from './_shared.js';

/** "Die Pixel-Piraten!" → "die-pixel-piraten", like Str::slug in the engine. */
export function slug(value) {
    return String(value ?? '').replace(/ß/g, 'ss').normalize('NFKD').replace(/[̀-ͯ]/g, '')
        .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

export function isOpen(config, now) {
    return config.active && (!config.closes || now <= Date.parse(config.closes));
}

/** The name of the repository of a team, from the pattern of the config. GitHub allows 100 characters. */
export function repoName(config, team) {
    return String(config.name || '{year}-{team}').replace('{year}', String(config.year)).replace('{team}', team.slug).slice(0, 100);
}

/** GitHub usernames: letters, digits and single hyphens inside, at most 39 characters. */
const USERNAME = /^[a-z\d](?:[a-z\d]|-(?=[a-z\d])){0,38}$/i;

/**
 * Checks the usernames of a request. Accepts a list or a text with names separated by commas, spaces or lines,
 * with or without @ or a profile link. Returns the errors and the names, each once.
 */
export function parseUsers(input, max) {
    const raw = Array.isArray(input) ? input : String(input ?? '').split(/[\s,;]+/);
    const users = [];
    const invalid = [];

    for (const value of raw) {
        const name = String(value ?? '').trim().replace(/^https?:\/\/(www\.)?github\.com\//i, '').replace(/^@/, '').replace(/\/+$/, '');
        if (name === '') {
            continue;
        }
        if (!USERNAME.test(name)) {
            invalid.push(name.slice(0, 60));
        } else if (!users.some((user) => user.toLowerCase() === name.toLowerCase())) {
            users.push(name);
        }
    }

    return { users, invalid, tooMany: users.length > max };
}

/** The teams to choose from: the list of the site, or without a list the confirmed registrations. Remote teams too. */
export async function teams(env, config) {
    let list = Array.isArray(config.teams) ? config.teams : [];

    if (!Array.isArray(config.teams) && env.JAM_DB) {
        const { results } = await env.JAM_DB.prepare("SELECT team_name FROM registrations WHERE year = ? AND status = 'confirmed'")
            .bind(config.year).all();
        list = results.map((row) => ({ name: row.team_name, slug: slug(row.team_name) }));
    }

    const seen = new Set();

    return list.map((team) => ({ name: team.name, slug: team.slug }))
        .filter((team) => team.slug !== '' && !seen.has(team.slug) && seen.add(team.slug))
        .sort((a, b) => a.name.localeCompare(b.name, 'en', { sensitivity: 'base' }));
}

async function requests(db, config) {
    const { results } = await db.prepare('SELECT * FROM repo_requests WHERE year = ?').bind(config.year).all();

    return results.map((row) => ({ ...row, users: JSON.parse(row.users || '[]') }));
}

const findRequest = (db, config, team) => db.prepare('SELECT * FROM repo_requests WHERE year = ? AND team = ?').bind(config.year, team).first();

const repoUrl = (config, repo) => `https://github.com/${config.org}/${repo}`;

const teamDescription = (config, team) => `${config.siteName} ${config.year}: ${team.name}`;

const sleep = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });

/** One call of the GitHub API. Returns the status and the parsed body, or status 0 when GitHub cannot be reached. */
export async function github(deps, env, method, path, body) {
    try {
        const response = await deps.fetch(`https://api.github.com${path}`, {
            method,
            headers: {
                accept: 'application/vnd.github+json',
                authorization: `Bearer ${env.JAM_GITHUB_TOKEN}`,
                'content-type': 'application/json',
                'user-agent': 'jam-engine',
                'x-github-api-version': '2022-11-28',
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        const data = response.status === 204 ? {} : await response.json().catch(() => ({}));

        return { status: response.status, data };
    } catch (error) {
        console.error(`GitHub ${method} ${path} failed: ${error}`);

        return { status: 0, data: {} };
    }
}

/**
 * The accounts of the usernames, with the spelling GitHub uses. Unknown names are returned separately.
 * Returns null when GitHub cannot be asked.
 */
async function lookUp(deps, env, users) {
    const found = [];
    const unknown = [];

    for (const user of users) {
        const result = await github(deps, env, 'GET', `/users/${encodeURIComponent(user)}`);
        if (result.status === 200 && result.data.login) {
            found.push(result.data.login);
        } else if (result.status === 404) {
            unknown.push(user);
        } else {
            return null;
        }
    }

    return { found, unknown };
}

/**
 * Adds the people to the team of the repository on GitHub, as maintainers. GitHub invites who is not in the
 * organisation yet. Returns the names that could not be added.
 */
export async function invite(deps, env, config, team, users) {
    const failed = [];

    for (const user of users) {
        const result = await github(deps, env, 'PUT', `/orgs/${config.org}/teams/${team}/memberships/${encodeURIComponent(user)}`, { role: 'maintainer' });
        if (result.status !== 200) {
            console.error(`Adding ${user} to ${team} failed: ${answer(result)}`);
            failed.push(user);
        }
    }

    return failed;
}

/** A short text of a failed call to GitHub, for the logs and the admin page. */
const answer = (result) => `${result.status || 'no answer'}${result.data?.message ? ` ${String(result.data.message).slice(0, 200)}` : ''}`;

/**
 * Creates the team of a repository in the organisation, or takes the one of that name that is there, and gives it
 * admin rights on the repository. Both steps are tried again a few times: GitHub can fail for a moment, and a
 * repository made from a template can take a moment before GitHub knows it.
 * Returns null, or what went wrong.
 */
export async function connectTeam(deps, env, config, repo, description) {
    const wait = deps.sleep ?? sleep;
    let created = null;
    for (let attempt = 0; attempt < 3; attempt++) {
        created = await github(deps, env, 'POST', `/orgs/${config.org}/teams`, { name: repo, description: description.slice(0, 200), privacy: 'closed' });
        if (created.status === 201) {
            break;
        }
        // The team is there already, for example from an earlier attempt.
        const existing = await github(deps, env, 'GET', `/orgs/${config.org}/teams/${repo}`);
        if (existing.status === 200) {
            created = existing;
            break;
        }
        await wait(1000 * (attempt + 1));
    }
    if (created.status !== 201 && created.status !== 200) {
        const problem = `Creating the team failed: ${answer(created)}`;
        console.error(`${repo}: ${problem}`);
        return problem;
    }

    let result = null;
    for (let attempt = 0; attempt < 5; attempt++) {
        result = await github(deps, env, 'PUT', `/orgs/${config.org}/teams/${repo}/repos/${config.org}/${repo}`, { permission: 'admin' });
        if (result.status === 204) {
            return null;
        }
        await wait(1000 * (attempt + 1));
    }
    const problem = `Giving the team its repository failed: ${answer(result)}`;
    console.error(`${repo}: ${problem}`);

    return problem;
}

/**
 * The team and the people of a repository that exists: connects the team and adds the people.
 * Returns the names that could not be added, and what went wrong, or null.
 */
async function completeRequest(deps, env, config, repo, description, users) {
    const teamProblem = await connectTeam(deps, env, config, repo, description);
    if (teamProblem !== null) {
        return { failed: [...users], problem: teamProblem };
    }

    const failed = await invite(deps, env, config, repo, users);

    return { failed, problem: failed.length > 0 ? `Adding people failed: ${failed.join(', ')}` : null };
}

/** Stores the outcome of a request: ready, or incomplete with what went wrong. */
async function storeOutcome(db, config, team, problem, now) {
    await db.prepare('UPDATE repo_requests SET status = ?, problem = ?, updated_at = ? WHERE year = ? AND team = ?')
        .bind(problem === null ? 'ready' : 'incomplete', problem, now, config.year, team).run();
}

/** The contact of a team: its confirmed registration, by name or by the slug of its name. */
async function contactOf(db, config, team) {
    const { results } = await db.prepare("SELECT team_name, contact_email FROM registrations WHERE year = ? AND status = 'confirmed'")
        .bind(config.year).all();
    const row = results.find((item) => item.team_name === team.name) ?? results.find((item) => slug(item.team_name) === team.slug);

    return row?.contact_email ?? null;
}

export function repoMail(to, team, request, config) {
    const engine = config.engines.find((item) => item.key === request.engine)?.label ?? request.engine;

    return {
        to,
        subject: `Your team repository: ${config.siteName} ${config.year}`,
        text: `A ${engine} repository on GitHub was requested for your team "${team.name}" at the ${config.siteName} ${config.year}:\n`
            + `${repoUrl(config, request.repo)}\n\n`
            + `People of the team: ${request.users.join(', ')}\n`
            + `Who is not in the GitHub organisation ${config.org} yet gets an invitation from GitHub by mail. `
            + `It can also be accepted at https://github.com/orgs/${config.org}/invitation\n`
            + 'Your team has admin rights on the repository. To add someone later, invite them in the settings of the repository '
            + '(Settings → Collaborators and teams).\n\n'
            + 'Was this not your team? Then someone chose the wrong team. Please reply to this mail, and we will fix it.\n\n'
            + `${config.siteName}\n${config.siteUrl}`,
    };
}

function view(config, list, rows, { organisers = false } = {}) {
    return list.map((team) => {
        const row = rows.find((item) => item.team === team.slug);
        const request = row ? {
            repo: row.repo,
            url: repoUrl(config, row.repo),
            engine: row.engine,
            status: row.status,
            ...(organisers ? { users: row.users, problem: row.problem ?? null, created_at: row.created_at, updated_at: row.updated_at } : {}),
        } : null;

        return { name: team.name, slug: team.slug, request };
    });
}

const configured = (env, config) => Boolean(env.JAM_DB && env.JAM_GITHUB_TOKEN && env.JAM_REPO_CODE && config.org);

async function codeMatches(env, code) {
    const expected = String(env.JAM_REPO_CODE ?? '').trim().toLowerCase();

    return expected !== '' && (await sha256(String(code ?? '').trim().toLowerCase())) === (await sha256(expected));
}

// Handlers for the public API

export async function handleStatus(request, env, deps, config) {
    if (!configured(env, config)) {
        return json(503, { error: 'not_configured' });
    }

    return json(200, {
        year: config.year,
        open: isOpen(config, deps.now),
        closes: config.closes,
        org: config.org,
        engines: config.engines,
        maxUsers: config.maxUsers,
        teams: view(config, await teams(env, config), await requests(env.JAM_DB, config)),
    });
}

/**
 * A team requests its repository: { team, engine, users, code }.
 * The usernames are checked with GitHub first, so a typo does not end in an invitation nobody gets.
 */
export async function handleRequest(request, env, deps, config) {
    if (!configured(env, config)) {
        return json(503, { error: 'not_configured' });
    }
    if (!isOpen(config, deps.now)) {
        return json(403, { error: 'closed' });
    }

    const db = env.JAM_DB;
    const input = await request.json().catch(() => ({}));
    if (!(await codeMatches(env, input.code))) {
        return json(403, { error: 'code' });
    }

    const team = (await teams(env, config)).find((item) => item.slug === input.team);
    if (!team) {
        return json(404, { error: 'not_found' });
    }
    const engine = config.engines.find((item) => item.key === input.engine);
    if (!engine) {
        return json(422, { error: 'engine' });
    }
    const { users, invalid, tooMany } = parseUsers(input.users, config.maxUsers);
    if (slug(String(input.users ?? '')) === team.slug || slug(users.join(' ')) === team.slug) {
        return json(422, { error: 'team_name' });
    }
    if (invalid.length > 0) {
        return json(422, { error: 'invalid_users', users: invalid });
    }
    if (users.length === 0 || tooMany) {
        return json(422, { error: users.length === 0 ? 'no_users' : 'too_many_users', max: config.maxUsers });
    }

    const existing = await findRequest(db, config, team.slug);
    if (existing && !(existing.status === 'creating' && deps.now - existing.updated_at > 5 * 60 * 1000)) {
        return json(409, { error: 'exists', repo: existing.repo, url: repoUrl(config, existing.repo) });
    }

    const accounts = await lookUp(deps, env, users);
    if (!accounts) {
        return json(502, { error: 'github' });
    }
    if (accounts.unknown.length > 0) {
        return json(422, { error: 'unknown_users', users: accounts.unknown });
    }

    // Claims the team. A request that left a claim behind more than five minutes ago (GitHub failed midway) is replaced.
    const repo = repoName(config, team);
    const claim = crypto.randomUUID();
    await db.prepare(`INSERT INTO repo_requests (year, team, repo, engine, users, status, claim, created_at, updated_at)
        VALUES (?1, ?2, ?3, ?4, ?5, 'creating', ?6, ?7, ?7)
        ON CONFLICT (year, team) DO UPDATE SET repo = excluded.repo, engine = excluded.engine, users = excluded.users, claim = excluded.claim,
            created_at = excluded.created_at, updated_at = excluded.updated_at
        WHERE repo_requests.status = 'creating' AND repo_requests.updated_at < ?8`)
        .bind(config.year, team.slug, repo, engine.key, JSON.stringify(accounts.found), claim, deps.now, deps.now - 5 * 60 * 1000).run();
    const mine = await findRequest(db, config, team.slug);
    if (mine?.claim !== claim) {
        return json(409, { error: 'exists', repo: mine?.repo, url: mine ? repoUrl(config, mine.repo) : undefined });
    }

    const created = await github(deps, env, 'POST', `/repos/${config.org}/${engine.template}/generate`, {
        owner: config.org,
        name: repo,
        description: teamDescription(config, team).slice(0, 350),
        private: true,
    });
    if (created.status !== 201) {
        // A repository of that name that is not in the database was made by hand, or is left from an earlier attempt.
        // Organisers sort it out, the claim is given up so that the team can try again afterwards.
        console.error(`Creating ${repo} failed with ${created.status}: ${JSON.stringify(created.data).slice(0, 300)}`);
        await db.prepare('DELETE FROM repo_requests WHERE year = ? AND team = ? AND claim = ?').bind(config.year, team.slug, claim).run();

        return json(created.status === 422 ? 409 : 502, { error: created.status === 422 ? 'repo_taken' : 'github' });
    }

    const { failed, problem } = await completeRequest(deps, env, config, repo, teamDescription(config, team), accounts.found);
    await storeOutcome(db, config, team.slug, problem, deps.now);

    const contact = await contactOf(db, config, team);
    if (contact) {
        await sendMail(deps, env, config, repoMail(contact, team, { repo, engine: engine.key, users: accounts.found }, config));
    }

    return json(201, { repo, url: repoUrl(config, repo), invited: accounts.found.filter((user) => !failed.includes(user)), failed });
}

// Handlers for the admin API. The middleware has checked the Access token before.

export async function handleAdminList(env, deps, config) {
    if (!configured(env, config)) {
        return json(503, { error: 'not_configured' });
    }

    return json(200, {
        year: config.year,
        open: isOpen(config, deps.now),
        closes: config.closes,
        org: config.org,
        engines: config.engines,
        source: Array.isArray(config.teams) ? 'list' : 'registrations',
        teams: view(config, await teams(env, config), await requests(env.JAM_DB, config), { organisers: true }),
    });
}

export async function handleAdminAction(request, env, deps, config) {
    if (!configured(env, config)) {
        return json(503, { error: 'not_configured' });
    }

    const input = await request.json().catch(() => ({}));
    const actions = { move, release, invite: inviteMore, remove, repair };

    if (!Object.hasOwn(actions, input.action)) {
        return json(400, { error: 'invalid_action' });
    }

    return actions[input.action](input, env, deps, config);
}

/**
 * Renames a repository and its team on GitHub. Something missing counts as renamed, so a broken request can be
 * cleaned up. Returns null, or the status of the call that failed.
 */
async function rename(deps, env, config, from, to) {
    const repo = await github(deps, env, 'PATCH', `/repos/${config.org}/${from}`, { name: to });
    if (repo.status !== 200 && repo.status !== 404) {
        return repo.status;
    }

    const team = await github(deps, env, 'PATCH', `/orgs/${config.org}/teams/${from}`, { name: to });

    return team.status === 200 || team.status === 404 ? null : team.status;
}

/**
 * Gives the repository of a team to another team without one, for a team that chose the wrong team in the list:
 * the repository is renamed and keeps its content and people. The contact of the new team gets the mail.
 */
async function move(input, env, deps, config) {
    const db = env.JAM_DB;
    const list = await teams(env, config);
    const from = list.find((item) => item.slug === input.team);
    const to = list.find((item) => item.slug === input.to);
    const row = from ? await findRequest(db, config, from.slug) : null;
    if (!row || !to) {
        return json(404, { error: 'not_found' });
    }
    if (await findRequest(db, config, to.slug)) {
        return json(409, { error: 'target_has_repo' });
    }

    const repo = repoName(config, to);
    const failed = await rename(deps, env, config, row.repo, repo);
    if (failed !== null) {
        return json(failed === 422 ? 409 : 502, { error: failed === 422 ? 'repo_taken' : 'github' });
    }

    await db.prepare('UPDATE repo_requests SET team = ?, repo = ?, updated_at = ? WHERE year = ? AND team = ?')
        .bind(to.slug, repo, deps.now, config.year, from.slug).run();

    const contact = await contactOf(db, config, to);
    if (contact) {
        await sendMail(deps, env, config, repoMail(contact, to, { repo, engine: row.engine, users: JSON.parse(row.users || '[]') }, config));
    }

    return json(200, { team: to.slug, repo });
}

/**
 * Frees a team for a new request: its repository is renamed to "<name>-released-N" and stays on GitHub with its
 * content and people, so nothing is lost. Organisers delete it on GitHub if it is of no use.
 */
async function release(input, env, deps, config) {
    const db = env.JAM_DB;
    const row = await findRequest(db, config, String(input.team ?? ''));
    if (!row) {
        return json(404, { error: 'not_found' });
    }

    let renamed = null;
    for (let n = 1; n <= 20 && renamed === null; n++) {
        const name = `${row.repo.slice(0, 85)}-released-${n}`;
        const failed = await rename(deps, env, config, row.repo, name);
        if (failed === null) {
            renamed = name;
        } else if (failed !== 422) {
            return json(502, { error: 'github' });
        }
    }
    if (renamed === null) {
        return json(409, { error: 'repo_taken' });
    }

    await db.prepare('DELETE FROM repo_requests WHERE year = ? AND team = ?').bind(config.year, row.team).run();

    return json(200, { released: row.team, repo: renamed });
}

/**
 * Finishes a request that created the repository but not its team or not all of its people, for example because
 * GitHub failed for a moment: connects the team and adds the people of the request again. People already in the
 * team stay, so it can run more than once.
 */
async function repair(input, env, deps, config) {
    const db = env.JAM_DB;
    const row = await findRequest(db, config, String(input.team ?? ''));
    const team = row ? (await teams(env, config)).find((item) => item.slug === row.team) : null;
    if (!row || !team) {
        return json(404, { error: 'not_found' });
    }

    const repo = await github(deps, env, 'GET', `/repos/${config.org}/${row.repo}`);
    if (repo.status === 404) {
        return json(409, { error: 'repo_missing' });
    }
    if (repo.status !== 200) {
        return json(502, { error: 'github' });
    }

    const users = JSON.parse(row.users || '[]');
    const { failed, problem } = await completeRequest(deps, env, config, row.repo, teamDescription(config, team), users);
    await storeOutcome(db, config, row.team, problem, deps.now);

    return json(200, { status: problem === null ? 'ready' : 'incomplete', problem, invited: users.filter((user) => !failed.includes(user)), failed });
}

/** Adds more people to the team of a repository. */
async function inviteMore(input, env, deps, config) {
    const db = env.JAM_DB;
    const row = await findRequest(db, config, String(input.team ?? ''));
    if (!row) {
        return json(404, { error: 'not_found' });
    }
    const { users, invalid } = parseUsers(input.users, 50);
    if (invalid.length > 0 || users.length === 0) {
        return json(422, { error: 'invalid_users', users: invalid });
    }

    const accounts = await lookUp(deps, env, users);
    if (!accounts) {
        return json(502, { error: 'github' });
    }
    if (accounts.unknown.length > 0) {
        return json(422, { error: 'unknown_users', users: accounts.unknown });
    }

    const failed = await invite(deps, env, config, row.repo, accounts.found);
    const known = JSON.parse(row.users || '[]');
    const all = [...known, ...accounts.found.filter((user) => !failed.includes(user) && !known.some((item) => item.toLowerCase() === user.toLowerCase()))];
    await db.prepare('UPDATE repo_requests SET users = ?, updated_at = ? WHERE year = ? AND team = ?')
        .bind(JSON.stringify(all), deps.now, config.year, row.team).run();

    return json(200, { invited: accounts.found.filter((user) => !failed.includes(user)), failed });
}

/**
 * Takes people out of the team of a repository, for a wrong username: GitHub ends the membership or the invitation.
 * Who is in no other request of the jam leaves the organisation too, so the seat is free again. Owners stay.
 * The names are not looked up, so an account that is gone can be removed from the list as well.
 */
async function remove(input, env, deps, config) {
    const db = env.JAM_DB;
    const row = await findRequest(db, config, String(input.team ?? ''));
    if (!row) {
        return json(404, { error: 'not_found' });
    }
    const { users, invalid } = parseUsers(input.users, 50);
    if (invalid.length > 0 || users.length === 0) {
        return json(422, { error: 'invalid_users', users: invalid });
    }

    const others = (await requests(db, config)).filter((item) => item.team !== row.team)
        .flatMap((item) => item.users.map((user) => user.toLowerCase()));
    const removed = [];
    const failed = [];

    for (const user of users) {
        const name = encodeURIComponent(user);
        const team = await github(deps, env, 'DELETE', `/orgs/${config.org}/teams/${row.repo}/memberships/${name}`);
        let ok = team.status === 204 || team.status === 404;

        if (ok && !others.includes(user.toLowerCase())) {
            const member = await github(deps, env, 'GET', `/orgs/${config.org}/memberships/${name}`);
            if (member.status === 200 && member.data.role !== 'admin') {
                const left = await github(deps, env, 'DELETE', `/orgs/${config.org}/memberships/${name}`);
                ok = left.status === 204 || left.status === 404;
            } else {
                ok = member.status === 200 || member.status === 404;
            }
        }

        if (ok) {
            removed.push(user);
        } else {
            console.error(`Removing ${user} from ${row.repo} failed`);
            failed.push(user);
        }
    }

    const gone = removed.map((user) => user.toLowerCase());
    const rest = JSON.parse(row.users || '[]').filter((user) => !gone.includes(user.toLowerCase()));
    await db.prepare('UPDATE repo_requests SET users = ?, updated_at = ? WHERE year = ? AND team = ?')
        .bind(JSON.stringify(rest), deps.now, config.year, row.team).run();

    return json(200, { removed, failed });
}
