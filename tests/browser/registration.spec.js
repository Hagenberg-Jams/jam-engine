import { expect, test } from '@playwright/test';

test.beforeEach(async ({ page }) => {
    await page.route('https://challenges.cloudflare.com/**', (route) => route.abort());
});

test('registers a team with a nickname and shows the placement', async ({ page }) => {
    let sent = null;
    await page.route('**/api/registration', (route) => {
        if (route.request().method() === 'GET') {
            return route.fulfill({ json: { open: true, capacity: 10, seats_left: 0 } });
        }
        sent = route.request().postDataJSON();
        return route.fulfill({ status: 201, json: { placement: 'waitlist' } });
    });
    await page.goto('/game/register.html');

    await expect(page.locator('#seats-left')).toContainText('All seats on site are taken');
    await expect(page.locator('#registration-intro')).toContainText('Register your team');
    await page.fill('#team_name', 'Night Owls');
    await page.fill('#contact_email', 'lead@example.org');
    await expect(page.locator('input[name=programs]')).toHaveCount(0);
    const people = page.locator('.member');
    await expect(people).toHaveCount(2);
    await people.nth(0).locator('[data-field=real_name]').fill('Ann Real');
    await people.nth(0).locator('[data-field=nickname]').fill('Annie');
    await people.nth(0).locator('[data-field=show_as][value=nick]').check();
    await people.nth(0).locator('[data-field=program]').selectOption('Game Design');
    await people.nth(1).locator('[data-field=real_name]').fill('Bo Real');
    await people.nth(1).locator('[data-field=program]').selectOption('Software Engineering');
    await people.nth(1).locator('[data-field=remote]').check();
    await page.locator('#add-member').click();
    await expect(people).toHaveCount(3);
    await expect(page.locator('#add-member')).toBeHidden();
    await people.nth(2).locator('.remove-member').click();
    await page.check('input[name=wish][value=onsite_only]');
    await page.check('input[name=consent_privacy]');
    await page.check('input[name=consent_names]');
    await page.locator('#registration-form button[type=submit]').click();

    await expect(page.locator('#registration-message')).toContainText('waiting list');
    await expect(page.locator('#registration-form')).toBeHidden();
    await expect(page.locator('#registration-intro')).toBeHidden();
    expect(sent).toMatchObject({
        team_name: 'Night Owls',
        wish: 'onsite_only',
        consent_privacy: true,
        members: [
            { real_name: 'Ann Real', nickname: 'Annie', show_as: 'nick', program: 'Game Design', remote: false },
            { real_name: 'Bo Real', show_as: 'real', program: 'Software Engineering', remote: true },
        ],
    });
});

test('explains validation errors from the server', async ({ page }) => {
    await page.route('**/api/registration', (route) => (route.request().method() === 'GET'
        ? route.fulfill({ json: { open: true, capacity: 10, seats_left: 5 } })
        : route.fulfill({ status: 422, json: { error: 'validation', fields: ['members.1.real_name', 'members.0.program', 'consent_names'] } })));
    await page.goto('/game/register.html');
    await page.locator('#registration-form button[type=submit]').click();

    await expect(page.locator('#registration-errors')).toContainText('Person 2: please enter the real name.');
    await expect(page.locator('#registration-errors')).toContainText('Person 1: please choose from the list.');
    await expect(page.locator('#registration-errors')).toContainText('names may appear on the website');
    await expect(page.locator('#registration-form')).toBeVisible();
});

test('hides the form when the server says registration is closed', async ({ page }) => {
    await page.route('**/api/registration', (route) => route.fulfill({ json: { open: false, capacity: 10, seats_left: 5 } }));
    await page.goto('/game/register.html');

    await expect(page.locator('#registration-closed')).toBeVisible();
    await expect(page.locator('#registration-form')).toBeHidden();
    await expect(page.locator('#registration-intro')).toBeHidden();
});

test('loads, changes and cancels a registration with the link', async ({ page }) => {
    const registration = {
        team_name: 'Night Owls', contact_email: 'lead@example.org', programs: ['Software Engineering'], wish: 'onsite_only',
        comment: '', placement: 'remote', status: 'confirmed',
        members: [{ real_name: 'Ann Real', nickname: 'Annie', show_as: 'nick', discord: 'ann', program: 'Software Engineering', remote: true }],
    };
    const calls = [];
    await page.route('**/api/registration/self', (route) => {
        const method = route.request().method();
        calls.push({ method, auth: route.request().headers().authorization });
        if (method === 'GET') {
            return route.fulfill({ json: { registration, open: true } });
        }
        if (method === 'PUT') {
            return route.fulfill({ json: { registration: { ...registration, ...route.request().postDataJSON(), placement: 'remote' } } });
        }
        return route.fulfill({ json: { status: 'cancelled' } });
    });
    await page.goto('/game/register/edit.html#secret-token');

    await expect(page.locator('#team_name')).toHaveValue('Night Owls');
    await expect(page.locator('.member [data-field=nickname]')).toHaveValue('Annie');
    await expect(page.locator('input[name=wish][value=onsite_only]')).toBeChecked();
    await expect(page.locator('.member [data-field=remote]')).toBeChecked();
    await expect(page.locator('.member [data-field=program]')).toHaveValue('Software Engineering');
    await expect(page.locator('input[name=consent_privacy]')).toHaveCount(0);

    await page.fill('#team_name', 'Night Owls 2');
    await page.locator('#registration-form button[type=submit]').click();
    await expect(page.locator('#registration-message')).toContainText('Your changes are saved');

    await page.locator('#cancel-registration').click();
    await page.locator('#cancel-confirm').click();
    await expect(page.locator('#registration-message')).toContainText('cancelled');
    expect(calls.map((call) => call.method)).toEqual(['GET', 'PUT', 'DELETE']);
    expect(calls.every((call) => call.auth === 'Bearer secret-token')).toBe(true);
});

test('lists registrations for the organisers and confirms one', async ({ page }) => {
    const actions = [];
    const member = (real, nick, discord, remote = false) => ({ real_name: real, nickname: nick, show_as: nick ? 'nick' : 'real', discord, program: 'Game Design', remote });
    const data = {
        year: 2025, capacity: 10, seats_taken: 4,
        registrations: [
            { id: 'a', team_name: 'Night Owls', contact_email: 'lead@example.org', programs: [], wish: 'onsite_only', placement: 'onsite',
                status: 'pending', people: 5, onsite_people: 4, comment: 'Hi', created_at: 1,
                members: [member('Ann Real', 'Annie', 'ann'), member('Dee Real', '', '', true)] },
            { id: 'b', team_name: 'Early Birds', contact_email: 'b@example.org', programs: [], wish: 'onsite_only', placement: 'waitlist',
                status: 'pending', people: 2, onsite_people: 2, comment: '', created_at: 2, members: [member('Cy Real', '', '')] },
        ],
    };
    await page.route('**/api/admin/registrations', (route) => {
        if (route.request().method() === 'POST') {
            actions.push(route.request().postDataJSON());
            return route.fulfill({ json: { mailed: true } });
        }
        return route.fulfill({ json: data });
    });
    await page.goto('/game/admin/registrations.html');

    await expect(page.locator('#admin-list article')).toHaveCount(2);
    await expect(page.locator('#admin-list')).toContainText('Ann Real → shown as Annie · Game Design · Discord: ann');
    await expect(page.locator('#admin-list')).toContainText('Dee Real · Game Design · remote');
    await expect(page.locator('#admin-list')).toContainText('Not confirmed yet · On site · 5 people, 4 on site');
    await expect(page.locator('#admin-list')).toContainText('if full: waiting list');
    await expect(page.locator('#admin-list')).toContainText('Next on the waiting list, and 6 seats are free.');
    await expect(page.locator('#admin-summary')).toContainText('waiting for a seat');

    await expect(page.locator('#admin-list article').first().getByRole('button', { name: 'Delete' })).toBeDisabled();

    await page.locator('#admin-list article').first().getByRole('button', { name: 'Confirm' }).click();
    await expect.poll(() => actions.length).toBe(1);
    expect(actions[0]).toEqual({ action: 'confirm', id: 'a', notify: true });
});

test('shows warnings, changes the contact address and merges two teams', async ({ page }) => {
    const actions = [];
    const member = (real, discord = '') => ({ real_name: real, nickname: '', show_as: 'real', discord, program: 'Game Design', remote: false });
    const registration = (id, name, email, members, warnings = []) => ({ id, team_name: name, contact_email: email, programs: [], wish: 'onsite_preferred',
        placement: 'onsite', status: 'pending', people: members.length, onsite_people: members.length, comment: '', created_at: 1, members, warnings });
    const data = {
        year: 2025, capacity: 10, seats_taken: 5,
        registrations: [
            registration('a', 'Macro', 'max@schol.example', [member('Max Hartner'), member('Faris Lehner', 'aries')],
                [{ kind: 'duplicate', text: 'Same team name as a later registration.' }]),
            registration('b', 'Macro 2', 'max@school.example', [member('Hartner Max'), member('Faris L.', 'Aries'), member('Neu Person')]),
        ],
    };
    await page.route('**/api/admin/registrations', (route) => {
        if (route.request().method() === 'POST') {
            actions.push(route.request().postDataJSON());
            return route.fulfill({ json: { mailed: true } });
        }
        return route.fulfill({ json: data });
    });
    await page.goto('/game/admin/registrations.html');

    const first = page.locator('#admin-list article').first();
    const second = page.locator('#admin-list article').nth(1);
    await expect(first.locator('.warnings')).toContainText('Same team name as a later registration.');
    await expect(second.locator('.warnings')).toHaveCount(0);

    await first.getByRole('button', { name: 'Change e-mail' }).click();
    await first.locator('input[name=contact_email]').fill('max@school.example');
    await first.getByRole('button', { name: 'Save address' }).click();
    await expect.poll(() => actions.length).toBe(1);
    expect(actions[0]).toEqual({ action: 'email', contact_email: 'max@school.example', id: 'a', notify: true });

    await second.getByRole('button', { name: 'Merge into…' }).click();
    await expect(second.locator('form')).toContainText('Afterwards: 3 people (Max Hartner, Faris Lehner, Neu Person)');
    await second.locator('select[name=team_name]').selectOption('Macro 2');
    await page.locator('#send-mail').uncheck();
    await second.getByRole('button', { name: 'Merge', exact: true }).click();
    await expect.poll(() => actions.length).toBe(2);
    expect(actions[1]).toEqual({ action: 'merge', into: 'a', team_name: 'Macro 2', contact_email: 'max@schol.example', id: 'b', notify: false });
});

test('edits the people of a team as lines', async ({ page }) => {
    let sent = null;
    const members = [
        { real_name: 'Ann Real', nickname: 'Annie', show_as: 'nick', discord: 'ann', program: 'Game Design', remote: false },
        { real_name: 'Hato', nickname: '', show_as: 'real', discord: '', program: 'Game Design', remote: false },
        { real_name: 'Dee Real', nickname: '', show_as: 'real', discord: '', program: '', remote: true },
    ];
    await page.route('**/api/admin/registrations', (route) => {
        if (route.request().method() === 'POST') {
            sent = route.request().postDataJSON();
            return route.fulfill({ json: { mailed: true } });
        }
        return route.fulfill({ json: { year: 2025, capacity: null, seats_taken: 0, registrations: [{ id: 'a', team_name: 'Owls', contact_email: 'a@example.org',
            programs: [], wish: 'onsite_preferred', placement: 'onsite', status: 'confirmed', people: 3, onsite_people: 2, comment: '', created_at: 1, members, warnings: [] }] } });
    });
    await page.goto('/game/admin/registrations.html');

    const card = page.locator('#admin-list article').first();
    await card.getByRole('button', { name: 'Edit team' }).click();
    const people = card.locator('textarea[name=members]');
    await expect(people).toHaveValue('Ann Real; Annie; ann; ; Game Design\nHato; ; ; ; Game Design\nDee Real; ; ; remote');

    await people.fill('Ann Real; Annie; ann; ; Game Design\nDee Real; ; ; remote\nEmily New; ; ; ; DA.ba\nBo Short; remote');
    await card.locator('input[name=team_name]').fill('Night Owls');
    await card.getByRole('button', { name: 'Save team' }).click();

    await expect.poll(() => sent).not.toBeNull();
    expect(sent).toEqual({ action: 'edit', id: 'a', notify: true, registration: { team_name: 'Night Owls', members: [
        { real_name: 'Ann Real', nickname: 'Annie', discord: 'ann', remote: false, program: 'Game Design' },
        { real_name: 'Dee Real', nickname: '', discord: '', remote: true, program: '' },
        { real_name: 'Emily New', nickname: '', discord: '', remote: false, program: 'DA.ba' },
        { real_name: 'Bo Short', nickname: '', discord: '', remote: true, program: '' },
    ] } });
});

test('shows why a merge failed', async ({ page }) => {
    const member = { real_name: 'A', nickname: '', show_as: 'real', discord: '', program: '', remote: false };
    const registration = (id) => ({ id, team_name: `Team ${id}`, contact_email: `${id}@example.org`, programs: [], wish: 'onsite_preferred', placement: 'onsite',
        status: 'pending', people: 1, onsite_people: 1, comment: '', created_at: 1, members: [{ ...member, real_name: id }], warnings: [] });
    await page.route('**/api/admin/registrations', (route) => (route.request().method() === 'POST'
        ? route.fulfill({ status: 422, json: { error: 'too_many_people', people: 7, max: 6 } })
        : route.fulfill({ json: { year: 2025, capacity: null, seats_taken: 0, registrations: [registration('x'), registration('y')] } })));
    await page.goto('/game/admin/registrations.html');

    const card = page.locator('#admin-list article').first();
    await card.getByRole('button', { name: 'Merge into…' }).click();
    await card.getByRole('button', { name: 'Merge', exact: true }).click();
    await expect(page.locator('#admin-error')).toContainText('the merged team would have 7 people, at most 6 are allowed');
});

test('adds a registration from an earlier form', async ({ page }) => {
    let sent = null;
    await page.route('**/api/admin/registrations', (route) => {
        if (route.request().method() === 'POST') {
            sent = route.request().postDataJSON();
            return route.fulfill({ status: 201, json: { mailed: true } });
        }
        return route.fulfill({ json: { year: 2025, capacity: 10, seats_taken: 0, registrations: [] } });
    });
    await page.goto('/game/admin/registrations.html');

    await page.locator('#admin-add summary').click();
    await page.fill('#admin-add-form [name=team_name]', 'Old Form');
    await page.fill('#admin-add-form [name=contact_email]', 'old@example.org');
    await page.fill('#admin-add-form [name=members]', 'Ann Real; Annie; ann\nBo Real\nCy Real;;; remote');
    await page.locator('#admin-add-form button[type=submit]').click();

    await expect.poll(() => sent).not.toBeNull();
    expect(sent).toMatchObject({
        action: 'create',
        status: 'confirmed',
        notify: true,
        registration: {
            team_name: 'Old Form',
            contact_email: 'old@example.org',
            members: [
                { real_name: 'Ann Real', nickname: 'Annie', discord: 'ann', show_as: 'nick', remote: false },
                { real_name: 'Bo Real', nickname: '', show_as: 'real', remote: false },
                { real_name: 'Cy Real', nickname: '', show_as: 'real', remote: true },
            ],
        },
    });
});
