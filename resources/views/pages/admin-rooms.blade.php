@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
@php
    $button = 'px-3 py-1 rounded border border-primary-600 text-sm cursor-pointer transition-colors hover:bg-gray-100 dark:hover:bg-gray-800 active:bg-gray-200 dark:active:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed';
    $field = 'rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-2 py-1';
@endphp

<section class="bg-primary-600 text-white py-12 print:py-2 print:bg-white print:text-black">
    <div class="container mx-auto px-4">
        <h1 class="text-3xl md:text-4xl font-bold mb-2">Rooms {{ $year }}</h1>
        <p class="text-primary-200 print:hidden">Only organisers signed in through Cloudflare Access can see this page. Teams choose their room at <a class="underline" href="/rooms">/rooms</a>: anyone of a team picks the team from the list.</p>
    </div>
</section>

<section class="py-8">
    <div class="container mx-auto px-4">
        <div id="admin-summary" class="flex flex-wrap gap-4 mb-6 print:hidden" aria-live="polite"></div>

        <div class="flex flex-wrap gap-3 items-center mb-6 print:hidden">
            <button type="button" id="refresh" class="{{ $button }}">Refresh</button>
            <button type="button" id="print" class="{{ $button }}">Print</button>
            <button type="button" id="mail-links" class="{{ $button }}"></button>
            <button type="button" id="mail-links-confirm" class="hidden {{ $button }} bg-primary-600 text-white hover:bg-primary-700">Yes, send the mails</button>
            <span class="text-sm text-gray-600 dark:text-gray-400 w-full">Optional: teams can choose without a link. A mail with a room link gives the contact a new private link, and the older link stops working. Confirming a team on site sends the link too.</span>
        </div>

        <div id="admin-status" class="rounded-lg p-4 mb-6 bg-gray-100 dark:bg-gray-800 print:hidden" role="status" aria-live="polite"></div>
        <div id="mail-result" class="hidden rounded-lg p-4 mb-6 bg-green-100 dark:bg-green-900 text-green-900 dark:text-green-100 print:hidden" role="status" aria-live="polite"></div>
        <div id="admin-error" class="hidden rounded-lg p-4 mb-6 bg-red-100 dark:bg-red-900 text-red-900 dark:text-red-100" role="alert"></div>

        <div id="rooms" class="grid gap-6 lg:grid-cols-2 print:grid-cols-2 print:gap-3"><p>Loading…</p></div>

        <section class="mt-10 print:break-inside-avoid">
            <h2 class="text-2xl font-bold mb-3">Teams without a room</h2>
            <div id="unassigned"></div>
        </section>

        <form id="add-room" class="mt-10 rounded-lg border border-gray-300 dark:border-gray-700 p-4 flex flex-wrap gap-3 items-end print:hidden">
            <h2 class="text-xl font-bold w-full">Add a room</h2>
            <label class="text-sm flex flex-col gap-1">Name <input name="name" required maxlength="40" class="{{ $field }}"></label>
            <label class="text-sm flex flex-col gap-1 grow">Features <input name="features" maxlength="120" placeholder="Computers, graphic tablets" class="{{ $field }}"></label>
            <label class="text-sm flex flex-col gap-1">Seats <input name="seats" type="number" min="1" max="1000" required class="{{ $field }} w-24"></label>
            <label class="text-sm flex flex-col gap-1">Max. teams <input name="max_teams" type="number" min="1" max="100" required value="4" class="{{ $field }} w-24"></label>
            <button type="submit" class="{{ $button }}">Add room</button>
        </form>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var roomsBox = document.getElementById('rooms');
    var unassignedBox = document.getElementById('unassigned');
    var errorBox = document.getElementById('admin-error');
    var statusBox = document.getElementById('admin-status');
    var mailLinks = document.getElementById('mail-links');
    var mailLinksConfirm = document.getElementById('mail-links-confirm');
    var data = null;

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

    function stat(label, value, warn) {
        var box = element('div', 'rounded-lg px-4 py-2 ' + (warn ? 'bg-amber-100 text-amber-900 dark:bg-amber-900 dark:text-amber-100' : 'bg-gray-100 dark:bg-gray-800'));
        box.appendChild(element('div', 'text-2xl font-bold', String(value)));
        box.appendChild(element('div', 'text-sm', label));
        return box;
    }

    function badge(text, kind) {
        var colours = {
            warn: 'bg-red-100 text-red-900 dark:bg-red-900 dark:text-red-100',
            info: 'bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-100'
        };
        return element('span', 'text-xs font-semibold px-2 py-1 rounded ' + colours[kind], text);
    }

    function when(iso) { return iso ? new Date(iso).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : ''; }

    var problems = {
        validation: function (body) { return 'check ' + (body.fields || []).join(', '); },
        name_taken: function () { return 'there is already a room with this name'; },
        not_found: function () { return 'it no longer exists, reload the page'; },
        no_registration: function () { return 'the team has no confirmed registration to mail'; }
    };

    function act(body) {
        return fetch('/api/admin/rooms', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'content-type': 'application/json' },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (result) {
                if (!response.ok) { throw new Error(problems[result.error] ? problems[result.error](result) : String(response.status)); }
                errorBox.classList.add('hidden');
                load();
                return result;
            });
        }).catch(function (error) { fail('The change failed (' + error.message + ').'); return null; });
    }

    function mailed(result) {
        if (!result) { return; }
        var box = document.getElementById('mail-result');
        box.classList.remove('hidden');
        box.textContent = result.mailed + (result.mailed === 1 ? ' mail' : ' mails') + ' sent.'
            + (result.failed.length ? ' Failed, their old link still works: ' + result.failed.join(', ') + '.' : '');
    }

    function teamRow(team, room) {
        var row = element('li', 'flex flex-wrap items-center gap-2 py-2 border-b border-gray-200 dark:border-gray-800');
        row.appendChild(element('span', 'font-semibold grow', team.name));
        row.appendChild(element('span', 'text-sm whitespace-nowrap', team.people + (team.people === 1 ? ' person' : ' people')));
        if (team.assigned_by === 'organisers') { row.appendChild(badge('by organisers', 'info')); }

        var move = element('select', '{{ $field }} text-sm print:hidden');
        move.setAttribute('aria-label', 'Room of ' + team.name);
        var none = element('option', '', 'No room');
        none.value = '';
        move.appendChild(none);
        data.rooms.forEach(function (item) {
            var option = element('option', '', item.name + ' (' + item.free + ' free)');
            option.value = String(item.id);
            option.selected = room !== null && item.id === room.id;
            move.appendChild(option);
        });
        move.addEventListener('change', function () { act({ action: 'assign', team: team.slug, room: move.value === '' ? null : Number(move.value) }); });
        row.appendChild(move);

        var link = element('button', '{{ $button }} print:hidden', 'Mail link');
        link.type = 'button';
        link.title = 'Mails the team a new link to choose its room. Its older link stops working.';
        link.addEventListener('click', function () {
            link.disabled = true;
            act({ action: 'link', team: team.slug }).then(mailed);
        });
        row.appendChild(link);
        return row;
    }

    function roomForm(room, form) {
        [['name', 'Name', 'text', room.name], ['features', 'Features', 'text', room.features], ['seats', 'Seats', 'number', room.seats],
            ['max_teams', 'Max. teams', 'number', room.max_teams], ['position', 'Order', 'number', room.position]].forEach(function (spec) {
            var label = element('label', 'text-sm flex flex-col gap-1' + (spec[0] === 'features' ? ' grow' : ''), spec[1]);
            var input = element('input', '{{ $field }}' + (spec[2] === 'number' ? ' w-20' : ''));
            input.name = spec[0];
            input.type = spec[2];
            input.value = spec[3];
            label.appendChild(input);
            form.appendChild(label);
        });
        var save = element('button', '{{ $button }}', 'Save');
        save.type = 'submit';
        form.appendChild(save);
        var remove = element('button', '{{ $button }} border-red-600', 'Delete room');
        remove.type = 'button';
        var really = element('button', 'hidden {{ $button }} border-red-600 bg-red-600 text-white', 'Yes, delete ' + room.name + (room.teams.length ? ' and take its teams out' : ''));
        really.type = 'button';
        remove.addEventListener('click', function () { really.classList.remove('hidden'); });
        really.addEventListener('click', function () { act({ action: 'delete', id: room.id }); });
        form.append(remove, really);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var values = {};
            ['name', 'features', 'seats', 'max_teams', 'position'].forEach(function (name) { values[name] = form.elements[name].value; });
            ['seats', 'max_teams', 'position'].forEach(function (name) { values[name] = Number(values[name]); });
            act({ action: 'update', id: room.id, room: values });
        });
    }

    function card(room) {
        var box = element('article', 'rounded-lg border border-gray-300 dark:border-gray-700 p-4 space-y-3 print:break-inside-avoid');
        var head = element('div', 'flex flex-wrap items-center gap-3');
        head.appendChild(element('h2', 'text-2xl font-bold', room.name));
        head.appendChild(element('span', 'text-sm', room.taken + ' / ' + room.seats + ' seats · ' + room.teams.length + ' / ' + room.max_teams + ' teams'));
        if (room.taken > room.seats) { head.appendChild(badge((room.taken - room.seats) + ' seats overbooked', 'warn')); }
        if (room.teams.length > room.max_teams) { head.appendChild(badge('too many teams', 'warn')); }
        var edit = element('button', '{{ $button }} ml-auto print:hidden', 'Edit');
        edit.type = 'button';
        head.appendChild(edit);
        box.appendChild(head);
        if (room.features) { box.appendChild(element('p', 'text-gray-700 dark:text-gray-300', room.features)); }

        var list = element('ul', '');
        room.teams.forEach(function (team) { list.appendChild(teamRow(team, room)); });
        if (room.teams.length === 0) { list.appendChild(element('li', 'text-gray-500 py-2', 'No team yet')); }
        box.appendChild(list);

        edit.addEventListener('click', function () {
            var old = box.querySelector('form');
            if (old) { old.remove(); return; }
            var form = element('form', 'flex flex-wrap gap-2 items-end rounded bg-gray-100 dark:bg-gray-800 p-3 print:hidden');
            roomForm(room, form);
            box.appendChild(form);
            form.querySelector('input').focus();
        });
        return box;
    }

    function render() {
        var seats = data.rooms.reduce(function (sum, room) { return sum + room.seats; }, 0);
        var assigned = data.rooms.reduce(function (sum, room) { return sum + room.teams.length; }, 0);
        var people = data.rooms.reduce(function (sum, room) { return sum + room.taken; }, 0)
            + data.unassigned.reduce(function (sum, team) { return sum + team.people; }, 0);
        var summary = document.getElementById('admin-summary');
        summary.textContent = '';
        summary.append(stat('rooms', data.rooms.length), stat('seats', seats), stat('people on site', people, people > seats),
            stat('teams with a room', assigned), stat('teams without a room', data.unassigned.length, data.unassigned.length > 0),
            stat('on site, not confirmed yet', data.pending, data.pending > 0));

        statusBox.textContent = data.open
            ? 'Teams can choose' + (data.closes ? ' until ' + when(data.closes) : '') + '.'
            : 'The room choice is closed for teams. You can still move teams here.';
        statusBox.textContent += data.source === 'list'
            ? ' Teams and their people on site come from _data/teams/' + data.year + '.yaml, like on the upload page.'
            : ' Teams are the confirmed registrations on site.';

        mailLinks.textContent = 'Mail the room link to the ' + data.unassigned.length + (data.unassigned.length === 1 ? ' team' : ' teams') + ' without a room';
        mailLinks.disabled = data.unassigned.length === 0;
        mailLinksConfirm.classList.add('hidden');

        roomsBox.textContent = '';
        data.rooms.forEach(function (room) { roomsBox.appendChild(card(room)); });
        if (data.rooms.length === 0) { roomsBox.appendChild(element('p', '', 'No rooms yet. Add one below.')); }

        unassignedBox.textContent = '';
        var list = element('ul', '');
        data.unassigned.forEach(function (team) { list.appendChild(teamRow(team, null)); });
        if (data.unassigned.length === 0) { list.appendChild(element('li', 'text-gray-500', 'Every team has a room.')); }
        unassignedBox.appendChild(list);
    }

    function load() {
        fetch('/api/admin/rooms', { cache: 'no-store', credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) { throw new Error(response.status); }
                return response.json();
            })
            .then(function (result) { data = result; render(); })
            .catch(function (error) { fail('Could not load the rooms (' + error.message + '). Reload the page to sign in again.'); });
    }

    document.getElementById('refresh').addEventListener('click', load);
    document.getElementById('print').addEventListener('click', function () { window.print(); });
    mailLinks.addEventListener('click', function () { mailLinksConfirm.classList.remove('hidden'); });
    mailLinksConfirm.addEventListener('click', function () {
        mailLinksConfirm.classList.add('hidden');
        mailLinks.disabled = true;
        act({ action: 'links' }).then(mailed);
    });

    var addForm = document.getElementById('add-room');
    addForm.addEventListener('submit', function (event) {
        event.preventDefault();
        act({ action: 'create', room: {
            name: addForm.elements.name.value,
            features: addForm.elements.features.value,
            seats: Number(addForm.elements.seats.value),
            max_teams: Number(addForm.elements.max_teams.value)
        } }).then(function (result) { if (result) { addForm.reset(); } });
    });

    load();
});
</script>
@endpush
