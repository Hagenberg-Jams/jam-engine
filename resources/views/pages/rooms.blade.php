@extends('layouts.app')

@push('meta')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
@php
    use HagenbergJams\JamEngine\Rooms;

    $closes = Rooms::closes();
    $intro = (string) config('jam.rooms.texts.intro', '');
    $button = 'px-4 py-2 rounded-lg font-semibold cursor-pointer transition-colors disabled:cursor-not-allowed disabled:opacity-50';
@endphp

<section class="bg-primary-600 text-white py-16">
    <div class="container mx-auto px-4">
        <h1 class="text-4xl md:text-5xl font-bold mb-2">Rooms at the {{ config('hyde.name') }} {{ $year }}</h1>
        <p class="text-xl text-primary-200">Choose where your team sets up, so that the start runs smoothly.@if($closes) Open until {{ $closes->format('l, j F, H:i') }}.@endif</p>
    </div>
</section>

<section class="py-12">
    <div class="container mx-auto px-4">
        @if($intro !== '')
            <div class="prose dark:prose-invert max-w-none mb-8">{!! \Illuminate\Support\Str::markdown($intro) !!}</div>
        @endif

        <div id="rooms-message" class="hidden rounded-lg p-6 text-lg mb-8" role="status" aria-live="polite"></div>

        <div id="rooms-signin" class="hidden rounded-lg bg-gray-100 dark:bg-gray-800 p-6 mb-8">
            <label for="team-select" class="block font-semibold mb-2">Your team</label>
            <select id="team-select" class="w-full max-w-xl rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 px-3 py-2">
                <option value="">Choose your team…</option>
            </select>
            <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">Anyone of your team can choose the room. Only confirmed teams on site are in the list.
                Your team is missing? Write to <a class="text-primary-600 dark:text-primary-400 underline" href="mailto:{{ config('jam.email') }}">{{ config('jam.email') }}</a>.</p>
        </div>

        <div id="team-panel" class="hidden rounded-lg border-2 border-primary-600 p-6 mb-8 flex flex-wrap gap-4 items-center justify-between">
            <div>
                <p class="text-sm uppercase tracking-wide text-gray-600 dark:text-gray-400">Your team</p>
                <p id="team-name" class="text-2xl font-bold"></p>
                <p id="team-room" class="text-lg"></p>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="button" id="leave-room" class="hidden {{ $button }} border border-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800">Leave this room</button>
                <button type="button" id="other-team" class="hidden {{ $button }} border border-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800">Not your team?</button>
            </div>
        </div>

        <div id="rooms" class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3"><p>Loading…</p></div>

        <div id="unassigned-box" class="hidden mt-10">
            <h2 class="text-2xl font-bold mb-3">Teams without a room yet</h2>
            <ul id="unassigned" class="flex flex-wrap gap-2"></ul>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var token = new URLSearchParams(location.hash.slice(1)).get('t') || location.hash.slice(1);
    var roomsBox = document.getElementById('rooms');
    var message = document.getElementById('rooms-message');
    var leave = document.getElementById('leave-room');
    var picker = document.getElementById('team-select');
    var other = document.getElementById('other-team');
    // Without a private link, the team chosen in the list, remembered in this browser.
    var chosen = token ? '' : (localStorage.getItem('jam-rooms-team') || '');
    var state = null;
    var busy = false;

    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function show(text, kind) {
        message.textContent = text;
        message.className = 'rounded-lg p-6 text-lg mb-8 ' + (kind === 'error'
            ? 'bg-red-100 dark:bg-red-900 text-red-900 dark:text-red-100'
            : 'bg-green-100 dark:bg-green-900 text-green-900 dark:text-green-100');
    }

    function hide() { message.className = 'hidden'; }

    function request(method, body) {
        var headers = { 'content-type': 'application/json' };
        if (token) { headers.authorization = 'Bearer ' + token; }
        return fetch('/api/rooms', { method: method, cache: 'no-store', headers: headers, body: body ? JSON.stringify(body) : undefined })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (data) { return { status: response.status, data: data }; });
            });
    }

    function people(count) { return count + (count === 1 ? ' person' : ' people'); }

    /** Whether the team fits into the room, without counting itself if it is in there already. */
    function fit(room) {
        var team = state.team;
        var others = room.teams.length - (team.room === room.id ? 1 : 0);
        var taken = room.taken - (team.room === room.id ? team.people : 0);
        if (others >= room.max_teams) { return 'This room already has ' + room.max_teams + (room.max_teams === 1 ? ' team.' : ' teams.'); }
        if (taken + team.people > room.seats) { return 'Not enough free seats for your team.'; }
        return null;
    }

    function choose(room) {
        if (busy) { return; }
        busy = true;
        request('POST', { team: token ? undefined : chosen, room: room ? room.id : null }).then(function (result) {
            busy = false;
            if (result.status >= 300) {
                var problems = {
                    full: 'Someone was faster: this room no longer has space for your team. Please choose another one.',
                    closed: 'The room choice is closed. Please talk to the organisers on site.',
                    not_confirmed: 'Your registration is not confirmed yet.',
                    remote: 'Your team takes part remotely, so it needs no room.',
                    not_found: 'Your team is not in the list anymore. Please reload the page.',
                    not_listed: 'Your team is not in the list of teams on site. Please write to us.'
                };
                show(problems[result.data.error] || 'That did not work (' + result.status + '). Please try again.', 'error');
                return load();
            }
            show(room ? 'Done! Your team sets up in ' + room.name + '.' : 'Your team has no room now.', 'ok');
            load();
        }).catch(function () { busy = false; show('That did not work. Please check your connection and try again.', 'error'); });
    }

    function card(room) {
        var team = state.team;
        var mine = team && team.room === room.id;
        var box = element('article', 'rounded-lg border p-5 flex flex-col gap-3 ' + (mine ? 'border-2 border-primary-600 bg-primary-50 dark:bg-primary-950' : 'border-gray-300 dark:border-gray-700'));

        var head = element('div', 'flex items-baseline justify-between gap-3');
        head.appendChild(element('h2', 'text-2xl font-bold', room.name));
        head.appendChild(element('span', 'text-sm text-gray-600 dark:text-gray-400 whitespace-nowrap', room.teams.length + ' of ' + room.max_teams + (room.max_teams === 1 ? ' team' : ' teams')));
        box.appendChild(head);
        if (room.features) { box.appendChild(element('p', 'text-gray-700 dark:text-gray-300', room.features)); }

        var bar = element('div', 'h-3 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden');
        bar.setAttribute('role', 'meter');
        bar.setAttribute('aria-valuemin', '0');
        bar.setAttribute('aria-valuemax', String(room.seats));
        bar.setAttribute('aria-valuenow', String(room.taken));
        bar.setAttribute('aria-label', 'Seats taken in ' + room.name);
        var fill = element('div', 'h-full ' + (room.taken > room.seats ? 'bg-red-600' : 'bg-primary-600'));
        fill.style.width = Math.min(100, Math.round(room.taken / room.seats * 100)) + '%';
        bar.appendChild(fill);
        box.appendChild(bar);
        box.appendChild(element('p', 'text-sm', room.free + ' of ' + room.seats + ' seats free'));

        var list = element('ul', 'space-y-1 grow');
        room.teams.forEach(function (item) {
            var line = element('li', 'flex justify-between gap-3');
            line.appendChild(element('span', mine && item.name === team.name ? 'font-bold' : '', item.name));
            line.appendChild(element('span', 'text-sm text-gray-600 dark:text-gray-400 whitespace-nowrap', people(item.people)));
            list.appendChild(line);
        });
        if (room.teams.length === 0) { list.appendChild(element('li', 'text-gray-500', 'No team yet')); }
        box.appendChild(list);

        if (team && team.reason === null && state.open) {
            if (mine) {
                box.appendChild(element('p', 'font-semibold text-primary-700 dark:text-primary-300', 'Your team sets up here.'));
            } else {
                var problem = fit(room);
                var action = element('button', '{{ $button }} bg-primary-600 text-white hover:bg-primary-700', team.room ? 'Move here' : 'Choose ' + room.name);
                action.type = 'button';
                action.disabled = problem !== null;
                action.addEventListener('click', function () { choose(room); });
                box.appendChild(action);
                if (problem) { box.appendChild(element('p', 'text-sm text-gray-600 dark:text-gray-400', problem)); }
            }
        }

        return box;
    }

    /** All teams on site, with their room, for the list. */
    function allTeams() {
        var teams = state.unassigned.map(function (item) { return { name: item.name, slug: item.slug, people: item.people, room: null }; });
        state.rooms.forEach(function (room) {
            room.teams.forEach(function (item) { teams.push({ name: item.name, slug: item.slug, people: item.people, room: room.id }); });
        });
        return teams.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }); });
    }

    function render() {
        if (!token) {
            var teams = allTeams();
            var mine = teams.filter(function (item) { return item.slug === chosen; })[0];
            state.team = mine ? { name: mine.name, slug: mine.slug, people: mine.people, room: mine.room, reason: null } : null;
            picker.length = 1;
            teams.forEach(function (item) {
                var option = element('option', '', item.name);
                option.value = item.slug;
                picker.appendChild(option);
            });
            picker.value = mine ? mine.slug : '';
        }
        var team = state.team;
        roomsBox.textContent = '';
        state.rooms.forEach(function (room) { roomsBox.appendChild(card(room)); });
        if (state.rooms.length === 0) { roomsBox.appendChild(element('p', '', 'The rooms are not set up yet. Please come back later.')); }

        var unassigned = document.getElementById('unassigned');
        unassigned.textContent = '';
        state.unassigned.forEach(function (item) {
            unassigned.appendChild(element('li', 'rounded-full bg-gray-100 dark:bg-gray-800 px-3 py-1', item.name + ' (' + item.people + ')'));
        });
        document.getElementById('unassigned-box').classList.toggle('hidden', state.unassigned.length === 0);

        document.getElementById('rooms-signin').classList.toggle('hidden', Boolean(team) || !state.open || Boolean(token));
        other.classList.toggle('hidden', !team || Boolean(token) || !state.open);
        document.getElementById('team-panel').classList.toggle('hidden', !team);
        if (team) {
            var room = state.rooms.filter(function (item) { return item.id === team.room; })[0];
            document.getElementById('team-name').textContent = team.name;
            document.getElementById('team-room').textContent = team.reason === 'not_confirmed' ? 'Your registration is not confirmed yet, so you cannot choose a room yet.'
                : team.reason === 'remote' ? 'Your team takes part remotely, so it needs no room.'
                : team.reason === 'not_listed' ? 'Your team is not in the list of teams on site yet. Please write to {{ config('jam.email') }}.'
                : people(team.people) + ' on site · ' + (room ? 'Room: ' + room.name : 'No room yet: choose one below.');
            leave.classList.toggle('hidden', !room || !state.open);
        }
        if (!state.open && !busy) {
            show('The room choice is closed. ' + (team && team.room ? '' : 'If your team has no room yet, please talk to the organisers on site.'), 'ok');
        }
    }

    function load() {
        return request('GET').then(function (result) {
            if (result.status === 404 && token) {
                token = '';
                show('This link is not valid anymore. Maybe you got a newer one by mail. You can still see the rooms below.', 'error');
                return load();
            }
            if (result.status >= 300) {
                roomsBox.textContent = 'The rooms could not be loaded. Please reload the page.';
                return;
            }
            state = result.data;
            render();
        }).catch(function () { roomsBox.textContent = 'The rooms could not be loaded. Please reload the page.'; });
    }

    leave.addEventListener('click', function () { hide(); choose(null); });
    picker.addEventListener('change', function () {
        chosen = picker.value;
        localStorage.setItem('jam-rooms-team', chosen);
        hide();
        render();
    });
    other.addEventListener('click', function () {
        chosen = '';
        localStorage.removeItem('jam-rooms-team');
        hide();
        render();
        picker.focus();
    });
    load();
});
</script>
@endpush
