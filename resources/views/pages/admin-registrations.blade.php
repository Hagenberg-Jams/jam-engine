@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
@php
    $button = 'px-3 py-1 rounded border text-sm cursor-pointer transition-colors hover:bg-gray-100 dark:hover:bg-gray-800 active:bg-gray-200 dark:active:bg-gray-700 '
        . 'disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-transparent';
@endphp

<section class="bg-primary-600 text-white py-12">
    <div class="container mx-auto px-4">
        <h1 class="text-3xl md:text-4xl font-bold mb-2">Registrations {{ $year }}</h1>
        <p class="text-primary-200">Only organisers signed in through Cloudflare Access can see this page.</p>
    </div>
</section>

<section class="py-8">
    <div class="container mx-auto px-4">
        <div id="admin-summary" class="flex flex-wrap gap-4 mb-6" aria-live="polite"></div>

        <div class="flex flex-wrap gap-3 items-center mb-6">
            <a class="{{ $button }} border-primary-600" href="/api/admin/export?placement=onsite">People on site (CSV)</a>
            <a class="{{ $button }} border-primary-600" href="/api/admin/export">Everyone (CSV)</a>
            <a class="{{ $button }} border-primary-600" href="/api/admin/export?format=teams">Teams for the website (JSON)</a>
            <button type="button" id="copy-discord" class="{{ $button }} border-primary-600">Copy Discord names</button>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" id="send-mail" checked> Mail the team about changes</label>
            <label class="flex items-center gap-2 text-sm">Show
                <select id="filter-status" class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1">
                    <option value="">all but cancelled</option>
                    <option value="pending">pending</option>
                    <option value="confirmed">confirmed</option>
                    <option value="declined">declined</option>
                    <option value="cancelled">cancelled</option>
                </select>
            </label>
        </div>

        <details id="admin-add" class="rounded-lg border border-gray-300 dark:border-gray-700 p-4 mb-6">
            <summary class="font-semibold cursor-pointer">Add a registration</summary>
            <p class="text-sm mt-2">For registrations from an earlier form. The team gets a mail with the link to check the details, choose the names shown on the website, or cancel.</p>
            <form id="admin-add-form" class="grid gap-3 mt-4 max-w-2xl">
                <label class="block"><span class="font-semibold">Team name</span>
                    <input name="team_name" required class="w-full rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1"></label>
                <label class="block"><span class="font-semibold">Contact e-mail</span>
                    <input name="contact_email" type="email" required class="w-full rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1"></label>
                <label class="block"><span class="font-semibold">People, one per line</span>
                    <textarea name="members" rows="5" required class="w-full rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1 font-mono text-sm"
                        placeholder="Real name; nickname; Discord; remote; programme"></textarea>
                    <span class="text-sm text-gray-600 dark:text-gray-400">Real name; nickname; Discord; remote; programme. Only the real name is needed. With a nickname, the nickname is shown. Write "remote" for people who only take part remotely, and the programme as its code, for example "Ann Real; ; ; ; MTD.ba".</span></label>
                <label class="block"><span class="font-semibold">Comment</span>
                    <input name="comment" class="w-full rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1"></label>
                <div class="flex flex-wrap gap-4">
                    <label class="flex items-center gap-2">Status
                        <select name="status" class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1">
                            <option value="confirmed">confirmed</option>
                            <option value="pending">not confirmed yet</option>
                        </select></label>
                    <label class="flex items-center gap-2">If full
                        <select name="wish" class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1">
                            <option value="onsite_preferred">remote</option>
                            <option value="onsite_only">waiting list</option>
                        </select></label>
                </div>
                <div><button type="submit" class="{{ $button }} border-primary-600">Add and mail the team</button></div>
            </form>
        </details>

        <div id="admin-error" class="hidden rounded-lg bg-red-100 dark:bg-red-900/40 p-4 mb-6" role="alert"></div>
        <div id="admin-list" class="space-y-4"></div>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('admin-list');
    var summary = document.getElementById('admin-summary');
    var errorBox = document.getElementById('admin-error');
    var filter = document.getElementById('filter-status');
    var state = { registrations: [], capacity: null, seats_taken: 0 };
    var labels = {
        pending: 'Not confirmed yet',
        confirmed: 'Confirmed',
        declined: 'Declined',
        cancelled: 'Cancelled by the team',
        onsite: 'On site',
        remote: 'Remote',
        waitlist: 'Waiting list',
        onsite_preferred: 'if full: remote',
        onsite_only: 'if full: waiting list',
        remote_wish: 'remote'
    };
    var label = function (value) { return labels[value] || value; };

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function fail(text) {
        errorBox.textContent = text;
        errorBox.classList.remove('hidden');
    }

    function load() {
        fetch('/api/admin/registrations', { cache: 'no-store', credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) { throw new Error(response.status); }
                return response.json();
            })
            .then(function (data) { state = data; render(); })
            .catch(function (error) { fail('Could not load the registrations (' + error.message + '). Reload the page to sign in again.'); });
    }

    function act(registration, body) {
        body.id = registration.id;
        body.notify = document.getElementById('send-mail').checked;
        return fetch('/api/admin/registrations', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) { throw new Error(problems[data.error] ? problems[data.error](data) : String(response.status)); }
                errorBox.classList.add('hidden');
                load();
            });
        }).catch(function (error) { fail('The change failed (' + error.message + ').'); });
    }

    var problems = {
        not_declined: function () { return 'decline the team first'; },
        not_active: function () { return 'the team is declined or cancelled'; },
        validation: function (data) { return 'check ' + (data.fields || []).join(', '); },
        too_many_people: function (data) { return 'the merged team would have ' + data.people + ' people, at most ' + data.max + ' are allowed'; },
        not_found: function () { return 'the team no longer exists, reload the page'; }
    };

    var field = 'rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1';

    function select(options, name) {
        var node = element('select', field);
        node.name = name;
        options.forEach(function (option) {
            var item = element('option', '', option.label);
            item.value = option.value;
            node.appendChild(item);
        });
        return node;
    }

    // A form under the buttons of a card, for the actions that need more than a click.
    function panel(card, build) {
        var old = card.querySelector('form');
        if (old) { old.remove(); }
        if (old && old.build === build) { return; }
        var form = element('form', 'flex flex-wrap gap-2 items-center mt-3 rounded bg-gray-100 dark:bg-gray-800 p-3');
        form.build = build;
        build(form);
        card.appendChild(form);
        var first = form.querySelector('input, select');
        if (first) { first.focus(); }
    }

    function emailForm(registration, form) {
        var input = element('input', field + ' min-w-64');
        input.type = 'email';
        input.required = true;
        input.name = 'contact_email';
        input.value = registration.contact_email;
        var save = element('button', '{{ $button }} border-primary-600', 'Save address');
        form.append(element('label', 'text-sm', 'Contact e-mail'), input, save,
            element('span', 'text-sm text-gray-600 dark:text-gray-400 w-full', 'With "Mail the team", the new address gets a new link to the registration. The old link stops working.'));
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            act(registration, { action: 'email', contact_email: input.value });
        });
    }

    // People as lines of "Real name; nickname; Discord; remote; programme", for adding and editing a team.
    // Short lines like "Real name; remote" still work. The programme can be its code, for example MTD.ba.
    function parseMembers(value) {
        return value.split('\n').map(function (line) { return line.trim(); }).filter(Boolean).map(function (line) {
            var parts = line.split(';').map(function (part) { return part.trim(); });
            var remote = false;
            var program = '';
            if (parts.length > 1 && parts.length < 4 && parts[parts.length - 1].toLowerCase() === 'remote') {
                remote = true;
                parts.pop();
            } else {
                remote = (parts[3] || '').toLowerCase() === 'remote';
                program = parts[4] || '';
            }
            return { real_name: parts[0] || '', nickname: parts[1] || '', discord: parts[2] || '', remote: remote, program: program };
        });
    }

    function programCode(program) {
        var match = /\(([^()]+)\)\s*$/.exec(program || '');
        return (match ? match[1] : program || '').trim();
    }

    function memberLine(member) {
        var parts = [member.real_name, member.nickname, member.discord, member.remote ? 'remote' : '', programCode(member.program)];
        while (parts.length > 1 && !parts[parts.length - 1]) { parts.pop(); }
        return parts.join('; ');
    }

    function editForm(registration, form) {
        var name = element('input', field + ' min-w-64');
        name.name = 'team_name';
        name.required = true;
        name.value = registration.team_name;
        var people = element('textarea', field + ' w-full font-mono text-sm');
        people.name = 'members';
        people.rows = Math.max(3, registration.members.length + 1);
        people.value = registration.members.map(memberLine).join('\n');
        form.append(element('label', 'text-sm', 'Team name'), name, people,
            element('span', 'text-sm text-gray-600 dark:text-gray-400 w-full', 'One person per line: Real name; nickname; Discord; remote; programme, for example "Ann Real; ; ann; ; MTD.ba". '
                + 'People are recognised by real name or Discord name and keep the name shown and, without a new one, their programme. The team keeps its seats if it does not grow.'),
            element('button', '{{ $button }} border-primary-600', 'Save team'));
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            act(registration, { action: 'edit', registration: { team_name: name.value, members: parseMembers(people.value) } });
        });
    }

    function mergeForm(registration, form, others) {
        var target = select(others.map(function (r) { return { value: r.id, label: r.team_name + ' (' + r.people + ' people)' }; }), 'into');
        var name = select([], 'team_name');
        var contact = select([], 'contact_email');
        var preview = element('p', 'text-sm w-full');
        var update = function () {
            var other = others.find(function (r) { return r.id === target.value; });
            [[name, other.team_name, registration.team_name], [contact, other.contact_email, registration.contact_email]].forEach(function (entry) {
                var values = entry[1] === entry[2] ? [entry[1]] : [entry[1], entry[2]];
                entry[0].replaceChildren.apply(entry[0], values.map(function (value) { var o = element('option', '', value); o.value = value; return o; }));
            });
            var people = other.members.concat(registration.members.filter(function (member) {
                return !other.members.some(function (person) { return samePerson(person, member); });
            }));
            preview.textContent = 'Afterwards: ' + people.length + ' people (' + people.map(function (p) { return p.real_name; }).join(', ') + '). '
                + '"' + registration.team_name + '" is removed, "' + other.team_name + '" keeps its place in the order of registration.';
        };
        target.addEventListener('change', update);
        update();
        form.append(element('label', 'text-sm', 'Into'), target, element('label', 'text-sm', 'Name'), name, element('label', 'text-sm', 'Contact'), contact,
            element('button', '{{ $button }} border-primary-600', 'Merge'), preview);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            act(registration, { action: 'merge', into: target.value, team_name: name.value, contact_email: contact.value });
        });
    }

    // The same rule as on the server: the same real name, in any order of the words, or the same Discord name.
    function fold(value) {
        return String(value || '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
    }
    function samePerson(a, b) {
        var name = function (value) { return fold(value).split(' ').filter(Boolean).sort().join(' '); };
        var discord = function (value) { return String(value || '').trim().toLowerCase().replace(/^@/, ''); };
        return (name(a.real_name) !== '' && name(a.real_name) === name(b.real_name)) || (discord(a.discord) !== '' && discord(a.discord) === discord(b.discord));
    }

    function tile(label, value) {
        var box = element('div', 'rounded-lg bg-gray-200 dark:bg-gray-800 px-4 py-3');
        box.appendChild(element('div', 'text-2xl font-bold', String(value)));
        box.appendChild(element('div', 'text-sm text-gray-600 dark:text-gray-400', label));
        return box;
    }

    function render() {
        var active = state.registrations.filter(function (r) { return r.status !== 'cancelled' && r.status !== 'declined'; });
        var sum = function (list, field) { return list.reduce(function (total, r) { return total + r[field]; }, 0); };
        var placed = function (placement) { return active.filter(function (r) { return r.placement === placement; }); };

        summary.replaceChildren(
            tile('teams', active.length),
            tile('people', sum(active, 'people')),
            tile(state.capacity ? 'on site of ' + state.capacity : 'on site', sum(placed('onsite'), 'onsite_people')),
            tile('remote', sum(active, 'people') - sum(placed('onsite'), 'onsite_people') - sum(placed('waitlist'), 'onsite_people')),
            tile('waiting for a seat', sum(placed('waitlist'), 'onsite_people')),
            tile('pending', state.registrations.filter(function (r) { return r.status === 'pending'; }).length)
        );

        var shown = state.registrations.filter(function (r) { return filter.value ? r.status === filter.value : r.status !== 'cancelled'; });
        var firstWaiting = state.registrations.find(function (r) { return r.placement === 'waitlist' && r.status !== 'cancelled' && r.status !== 'declined'; });
        var free = state.capacity ? state.capacity - state.seats_taken : null;

        list.replaceChildren.apply(list, shown.map(function (registration) {
            var card = element('article', 'rounded-lg border border-gray-300 dark:border-gray-700 p-4');
            var head = element('div', 'flex flex-wrap justify-between gap-2');
            head.appendChild(element('h2', 'text-xl font-bold', registration.team_name));
            head.appendChild(element('span', 'text-sm', label(registration.status) + ' · ' + label(registration.placement) + ' · ' + registration.people + ' people, ' + registration.onsite_people + ' on site · ' + new Date(registration.created_at).toLocaleString()));
            card.appendChild(head);

            if (registration === firstWaiting && free !== null && free >= registration.onsite_people) {
                card.appendChild(element('p', 'mt-2 font-semibold text-green-800 dark:text-green-300', 'Next on the waiting list, and ' + free + ' seats are free.'));
            }

            card.appendChild(element('p', 'text-sm mt-1', registration.contact_email + (state.capacity ? ' · ' + label(registration.wish === 'remote' ? 'remote_wish' : registration.wish) : '')));

            if ((registration.warnings || []).length > 0) {
                var hints = element('ul', 'mt-2 rounded bg-amber-100 dark:bg-amber-900/40 px-3 py-2 text-sm list-none warnings');
                registration.warnings.forEach(function (warning) { hints.appendChild(element('li', '', '⚠ ' + warning.text)); });
                card.appendChild(hints);
            }

            var people = element('ul', 'mt-2 list-disc pl-6');
            registration.members.forEach(function (member) {
                var shownAs = member.show_as === 'nick' && member.nickname ? ' → shown as ' + member.nickname : '';
                people.appendChild(element('li', '', member.real_name + shownAs + (member.program ? ' · ' + member.program : '') + (member.discord ? ' · Discord: ' + member.discord : '') + (member.remote ? ' · remote' : '')));
            });
            card.appendChild(people);

            if (registration.comment) {
                card.appendChild(element('p', 'mt-2 italic', registration.comment));
            }

            var actions = element('div', 'flex flex-wrap gap-2 mt-3 items-center');
            var add = function (label, body, className) {
                var button = element('button', '{{ $button }} ' + (className || 'border-gray-400'), label);
                button.type = 'button';
                button.addEventListener('click', function () { act(registration, body); });
                actions.appendChild(button);
                return button;
            };
            var green = 'border-green-700 text-green-800 dark:text-green-300 hover:bg-green-50 dark:hover:bg-green-900/30 active:bg-green-100 dark:active:bg-green-900/50';
            var red = 'border-red-700 text-red-800 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-900/30 active:bg-red-100 dark:active:bg-red-900/50';
            if (registration.status !== 'confirmed') { add('Confirm', { action: 'confirm' }, green); }
            if (registration.status !== 'declined') { add('Decline', { action: 'decline' }, red); }
            ['onsite', 'remote', 'waitlist'].forEach(function (placement) {
                if (registration.placement !== placement) { add('Move to ' + label(placement).toLowerCase(), { action: 'place', placement: placement }); }
            });
            var isActive = function (r) { return r.status !== 'cancelled' && r.status !== 'declined'; };
            if (isActive(registration)) {
                var others = state.registrations.filter(function (r) { return r !== registration && isActive(r); });
                var open = function (text, build) {
                    var button = element('button', '{{ $button }} border-gray-400', text);
                    button.type = 'button';
                    button.addEventListener('click', function () { panel(card, build); });
                    actions.appendChild(button);
                };
                open('Edit team', function (form) { editForm(registration, form); });
                open('Change e-mail', function (form) { emailForm(registration, form); });
                if (others.length > 0) {
                    open('Merge into…', function (form) { mergeForm(registration, form, others); });
                }
            }
            // Only declined or cancelled teams can be deleted, so that every team hears about it before.
            var removable = registration.status === 'declined' || registration.status === 'cancelled';
            var remove = element('button', '{{ $button }} ' + red + ' ml-auto', 'Delete');
            remove.type = 'button';
            remove.disabled = !removable;
            remove.title = removable ? 'Deletes the registration for good.' : 'Decline the team first. It gets a mail about it.';
            remove.addEventListener('click', function () {
                if (remove.getAttribute('data-armed')) {
                    act(registration, { action: 'delete' });
                } else {
                    remove.setAttribute('data-armed', '1');
                    remove.textContent = 'Really delete?';
                }
            });
            actions.appendChild(remove);
            card.appendChild(actions);

            return card;
        }));

        if (shown.length === 0) {
            list.replaceChildren(element('p', '', 'No registrations.'));
        }
    }

    filter.addEventListener('change', render);

    var addForm = document.getElementById('admin-add-form');
    addForm.addEventListener('submit', function (event) {
        event.preventDefault();
        errorBox.classList.add('hidden');
        var members = parseMembers(addForm.elements.members.value).map(function (member) {
            member.show_as = member.nickname ? 'nick' : 'real';
            return member;
        });
        fetch('/api/admin/registrations', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify({
                action: 'create',
                status: addForm.elements.status.value,
                notify: document.getElementById('send-mail').checked,
                registration: {
                    team_name: addForm.elements.team_name.value,
                    contact_email: addForm.elements.contact_email.value,
                    comment: addForm.elements.comment.value,
                    wish: addForm.elements.wish.value,
                    members: members
                }
            })
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) {
                    throw new Error(data.fields ? 'check ' + data.fields.join(', ') : String(response.status));
                }
                addForm.reset();
                load();
            });
        }).catch(function (error) { fail('Adding the registration failed (' + error.message + ').'); });
    });
    document.getElementById('copy-discord').addEventListener('click', function () {
        var names = state.registrations.filter(function (r) { return r.status !== 'cancelled' && r.status !== 'declined'; })
            .flatMap(function (r) { return r.members.map(function (m) { return m.discord; }); }).filter(Boolean);
        navigator.clipboard.writeText(names.join('\n'));
    });

    load();
});
</script>
@endpush
